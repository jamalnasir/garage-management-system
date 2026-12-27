<?php

namespace App\Models;

use App\Enums\Approval;
use App\Enums\ItemKind;
use App\Mail\PaymentReminder;
use App\Models\Concerns\Audited;
use App\Support\Totals;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use LogicException;

#[Fillable(['notes'])]
class Invoice extends Model
{
    use Audited;

    /** @var list<string> */
    protected array $auditExcept = ['number'];

    public function auditLabel(): string
    {
        return "Invoice {$this->number}";
    }

    public const STANDARD = 'standard';

    public const INSURER = 'insurer';

    public const EXCESS = 'excess';

    public const MAX_REMINDERS = 3;

    protected $attributes = [
        'kind' => self::STANDARD,
        'discount' => 0,
        'tax' => 0,
        'tax_rate' => 0,
        'taxable' => 0,
        'excess_deducted' => 0,
        'reminders_sent' => 0,
    ];

    protected function casts(): array
    {
        return [
            'tax_rate' => 'float',
            'tax_inclusive' => 'boolean',
            'issued_at' => 'datetime',
            'due_on' => 'date',
            'warranty_until' => 'date',
            'reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Invoice $invoice) {
            $invoice->number = sprintf('%s-%05d', config('garage.invoice_prefix'), $invoice->id);
            $invoice->saveQuietly();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at')->orderBy('id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('id');
    }

    /**
     * Invoices with money still owed after payments and credit notes.
     */
    public function scopeOutstanding(Builder $query): void
    {
        $query->whereRaw(
            'total - excess_deducted > (select coalesce(sum(amount), 0) from payments where payments.invoice_id = invoices.id)'
            .' + (select coalesce(sum(amount), 0) from credit_notes where credit_notes.invoice_id = invoices.id)'
        );
    }

    /**
     * Unpaid invoices whose due date has passed.
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->outstanding()->whereDate('due_on', '<', today());
    }

    /**
     * Overdue invoices the customer should be reminded about today: late
     * by the agreed number of days, not reminded within that many days,
     * and not chased more than three times.
     */
    public function scopeDueAReminder(Builder $query): void
    {
        $days = max(1, (int) config('garage.payment_reminder_days'));

        $query->overdue()
            ->whereDate('due_on', '<=', today()->subDays($days))
            ->where('reminders_sent', '<', self::MAX_REMINDERS)
            ->where(fn (Builder $query) => $query
                ->whereNull('reminded_at')
                ->orWhere('reminded_at', '<=', now()->subDays($days)->endOfDay()));
    }

    /**
     * Email the customer that this invoice is overdue and note it on the job.
     */
    public function sendReminder(?User $by = null): void
    {
        Mail::to($this->customer->email)->send(new PaymentReminder($this));

        $this->reminded_at = now();
        $this->reminders_sent++;
        $this->save();

        $this->jobCard->log("Payment reminder for invoice {$this->number} emailed to {$this->customer->email}.", $by);
    }

    /**
     * Bill the approved lines of a job card. Lines are copied so the invoice
     * stays as issued even if the job card is edited afterwards.
     */
    public static function issueFor(JobCard $jobCard, ?User $by = null, int $discount = 0, ?string $notes = null): self
    {
        $lines = $jobCard->items()->with(['part', 'service'])->where('approval', Approval::Approved)->get();

        if ($lines->isEmpty()) {
            throw new LogicException('A job card needs at least one approved line before it can be invoiced.');
        }

        return DB::transaction(function () use ($jobCard, $by, $discount, $notes, $lines) {
            // Two clicks on "Issue invoice" must not bill the job twice. The
            // job card row is held while this runs, and a second request
            // gets the invoice the first one made.
            JobCard::query()->whereKey($jobCard->id)->lockForUpdate()->first();

            if ($existing = self::query()->where('job_card_id', $jobCard->id)->where('kind', '!=', self::EXCESS)->first()) {
                return $existing;
            }

            // Anything billed has left the shelf, whether or not someone
            // remembered to issue it.
            $lines->each->issue($by);

            $totals = Totals::of($lines, $discount);
            $total = $totals->total;

            $insurer = $jobCard->insurer;

            // On an insurance job the insurer is billed for the work and
            // the excess is taken off what they owe.
            $excess = $insurer ? min($jobCard->excess, $total) : 0;
            $payer = $insurer ?? $jobCard->customer;

            $invoice = new self(['notes' => $notes]);
            $invoice->jobCard()->associate($jobCard);
            $invoice->customer()->associate($payer);
            $invoice->kind = $insurer ? self::INSURER : self::STANDARD;
            $invoice->claim_number = $insurer ? $jobCard->claim_number : null;
            $invoice->excess_deducted = $excess;
            $invoice->issuedBy()->associate($by);
            $invoice->subtotal = $totals->subtotal;
            $invoice->discount = $totals->discount;
            $invoice->tax_label = config('garage.tax_label');
            $invoice->tax_rate = $totals->rate;
            $invoice->tax_inclusive = $totals->inclusive;
            $invoice->taxable = $totals->taxable;
            $invoice->tax = $totals->tax;
            $invoice->total = $total;
            $invoice->seller_tax_number = config('garage.tax_number');
            $invoice->issued_at = now();
            $invoice->due_on = today()->addDays((int) $payer->payment_terms_days);
            // The invoice is under guarantee for as long as any line on it is.
            $longest = (int) $lines->max(fn (JobCardItem $line) => $line->warrantyMonths());
            $invoice->warranty_until = $longest > 0 ? today()->addMonths($longest) : null;
            $invoice->save();

            $excessInvoice = $excess > 0 ? self::issueExcess($invoice, $jobCard, $excess, $by) : null;

            // Deposits taken while the job was open now count against the
            // bill. On an insurance job that money came from the owner, so
            // it goes against their excess.
            Payment::query()
                ->where('job_card_id', $jobCard->id)
                ->whereNull('invoice_id')
                ->update(['invoice_id' => ($excessInvoice ?? $invoice)->id]);

            $invoice->items()->createMany($lines->map(fn (JobCardItem $line) => [
                'service_id' => $line->service_id,
                'kind' => $line->kind,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'hours' => round($line->quantity * ($line->hours ?? 0), 2),
                'unit_price' => $line->unit_price,
                'total' => $line->total,
                'cost' => (int) round($line->quantity * $line->unit_cost),
                'taxable' => $line->taxable,
                'warranty_until' => $line->warrantyMonths() > 0 ? today()->addMonths($line->warrantyMonths()) : null,
            ])->all());

            $jobCard->log("Invoice {$invoice->number} issued.", $by);

            return $invoice;
        });
    }

    /**
     * What the garage keeps: the total without tax.
     */
    public function net(): int
    {
        return $this->total - $this->tax;
    }

    /**
     * The owner's share of an insurance job: a single line for the policy
     * excess. It is a request for payment, not a second sale, so reports
     * leave it out of sales and tax.
     */
    private static function issueExcess(self $insurerInvoice, JobCard $jobCard, int $excess, ?User $by): self
    {
        $invoice = new self;
        $invoice->jobCard()->associate($jobCard);
        $invoice->customer()->associate($jobCard->customer_id);
        $invoice->issuedBy()->associate($by);
        $invoice->kind = self::EXCESS;
        $invoice->claim_number = $jobCard->claim_number;
        $invoice->subtotal = $excess;
        $invoice->tax_label = $insurerInvoice->tax_label;
        $invoice->total = $excess;
        $invoice->seller_tax_number = $insurerInvoice->seller_tax_number;
        $invoice->issued_at = $insurerInvoice->issued_at;
        $invoice->due_on = today();
        $invoice->save();

        $invoice->items()->create([
            'kind' => ItemKind::Labour,
            'description' => "Policy excess on invoice {$insurerInvoice->number}".($jobCard->claim_number ? ", claim {$jobCard->claim_number}" : ''),
            'quantity' => 1,
            'unit_price' => $excess,
            'total' => $excess,
            'taxable' => false,
        ]);

        return $invoice;
    }

    /**
     * The other invoice of an insurance job, if there is one.
     */
    public function sibling(): ?self
    {
        if ($this->kind === self::STANDARD) {
            return null;
        }

        return self::query()->where('job_card_id', $this->job_card_id)->whereKeyNot($this->id)->first();
    }

    public function isExcess(): bool
    {
        return $this->kind === self::EXCESS;
    }

    /**
     * True when lines carry different guarantee dates, so one date for
     * the whole invoice would mislead.
     */
    public function hasMixedWarranty(): bool
    {
        return $this->items->pluck('warranty_until')->map(fn ($date) => $date?->toDateString())->unique()->count() > 1;
    }

    public function isUnderWarranty(): bool
    {
        return $this->warranty_until !== null && ! $this->warranty_until->isBefore(today());
    }

    /**
     * Invoices that count as sales. An excess invoice only moves part of
     * an insurer's bill to the vehicle owner.
     */
    public function scopeSales(Builder $query): void
    {
        $query->where('kind', '!=', self::EXCESS);
    }

    public function amountPaid(): int
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (int) $this->attributes['payments_sum_amount'];
        }

        return (int) $this->payments->sum('amount');
    }

    public function amountCredited(): int
    {
        if (array_key_exists('credit_notes_sum_amount', $this->attributes)) {
            return (int) $this->attributes['credit_notes_sum_amount'];
        }

        return (int) $this->creditNotes->sum('amount');
    }

    /**
     * What the customer owes for this invoice once credit notes are taken off.
     */
    public function amountDue(): int
    {
        return max(0, $this->total - $this->excess_deducted - $this->amountCredited());
    }

    public function balance(): int
    {
        return max(0, $this->amountDue() - $this->amountPaid());
    }

    /**
     * Money the garage owes back, when a credit note follows a payment.
     */
    public function refundDue(): int
    {
        return max(0, $this->amountPaid() - $this->amountDue());
    }

    public function isPaid(): bool
    {
        return $this->balance() === 0;
    }

    public function isOverdue(): bool
    {
        return ! $this->isPaid() && $this->due_on !== null && $this->due_on->isBefore(today());
    }

    public function paymentStatus(): string
    {
        return match (true) {
            $this->refundDue() > 0 => 'Refund due',
            $this->amountDue() === 0 => 'Credited in full',
            $this->isPaid() => 'Paid',
            $this->isOverdue() => 'Overdue',
            $this->amountPaid() > 0 => 'Part paid',
            default => 'Unpaid',
        };
    }
}
