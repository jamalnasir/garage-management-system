<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[Fillable(['supplier_id', 'purchase_order_id', 'reference', 'received_on', 'notes'])]
class Purchase extends Model
{
    protected $attributes = [
        'credited' => 0,
        'paid' => 0,
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'paid_on' => 'date',
            'paid_by' => PaymentMethod::class,
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * Deliveries whose bill has not been paid yet.
     */
    public function scopeUnpaid(Builder $query): void
    {
        $query->whereRaw('total - credited > paid');
    }

    /**
     * What the garage owes suppliers across all unpaid deliveries.
     */
    public static function owed(): int
    {
        return (int) static::query()->unpaid()->sum(DB::raw('total - credited - paid'));
    }

    public function isPaid(): bool
    {
        return $this->amountOwed() === 0;
    }

    /**
     * The bill, less the value of anything sent back.
     */
    public function billed(): int
    {
        return max(0, $this->total - $this->credited);
    }

    /**
     * What is still to pay on the bill.
     */
    public function amountOwed(): int
    {
        return max(0, $this->billed() - $this->paid);
    }

    /**
     * Money the supplier owes back: parts returned after they were paid for.
     */
    public function creditDue(): int
    {
        return max(0, $this->paid - $this->billed());
    }

    /**
     * Hold this bill's row for the rest of the transaction and read its
     * counters again, so two people working on it at once cannot both
     * start from the same figures.
     */
    private function lockAndRefresh(): void
    {
        $fresh = static::query()->whereKey($this->id)->lockForUpdate()->first();

        $this->forceFill($fresh->only(['paid', 'credited', 'paid_on', 'paid_by']));
        $this->syncOriginal();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /**
     * Pay some or all of the bill. The bill is dated as settled by the
     * payment that clears it.
     *
     * @param  array{amount: int, method: string, paid_on: string, reference?: ?string}  $details
     */
    public function pay(array $details, ?User $by = null): SupplierPayment
    {
        return DB::transaction(function () use ($details, $by) {
            $this->lockAndRefresh();

            if ($details['amount'] > $this->amountOwed()) {
                throw ValidationException::withMessages([
                    'amount' => 'That is more than the '.Money::format($this->amountOwed()).' still owed on this bill.',
                ]);
            }

            $payment = $this->payments()->make($details);
            $payment->recordedBy()->associate($by);
            $payment->save();

            $this->paid += $payment->amount;

            if ($this->amountOwed() === 0) {
                $this->paid_on = $payment->paid_on;
                $this->paid_by = $payment->method;
            }

            $this->save();

            return $payment;
        });
    }

    /**
     * Take a payment off again, for one entered by mistake.
     */
    public function unpay(SupplierPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $this->lockAndRefresh();
            $payment->delete();

            $this->paid = max(0, $this->paid - $payment->amount);

            if ($this->amountOwed() > 0) {
                $this->paid_on = null;
                $this->paid_by = null;
            }

            $this->save();
        });
    }

    public function returns(): HasMany
    {
        return $this->hasMany(StockMovement::class)->where('type', MovementType::SupplierReturn)->oldest('id');
    }

    /**
     * Send parts back to the supplier. Stock goes down and the value comes
     * off the bill, at the price paid on this delivery.
     *
     * @param  array<int, float>  $quantities  keyed by purchase item id
     * @return int the value of what went back
     */
    public function sendBack(array $quantities, string $reason, ?User $by = null): int
    {
        return DB::transaction(function () use ($quantities, $reason, $by) {
            $this->lockAndRefresh();
            $credit = 0;

            foreach ($this->items()->with('part')->findMany(array_keys($quantities)) as $item) {
                $quantity = min($quantities[$item->id], $item->returnable());

                if ($quantity <= 0) {
                    continue;
                }

                $item->returned = round($item->returned + $quantity, 2);
                $item->save();

                $item->part->move(-$quantity, MovementType::SupplierReturn, [
                    'user_id' => $by?->id,
                    'purchase_id' => $this->id,
                    'note' => $reason,
                ]);

                $credit += (int) round($quantity * $item->unit_cost);
            }

            $this->credited += $credit;
            $this->save();

            return $credit;
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /**
     * Record a delivery: stock goes up and each part's cost price becomes
     * what was paid this time.
     *
     * @param  array<string, mixed>  $details
     * @param  list<array{part_id: int, quantity: float, unit_cost: int}>  $lines
     */
    public static function receive(array $details, array $lines, ?User $by = null): self
    {
        return DB::transaction(function () use ($details, $lines, $by) {
            $purchase = new self($details);
            $purchase->receivedBy()->associate($by);
            $purchase->total = (int) collect($lines)->sum(fn (array $line) => round($line['quantity'] * $line['unit_cost']));
            $purchase->save();

            $purchase->purchaseOrder?->markReceived();

            foreach ($lines as $line) {
                $purchase->items()->create($line);

                $part = Part::findOrFail($line['part_id']);
                $part->cost_price = $line['unit_cost'];
                $part->move($line['quantity'], MovementType::Purchase, [
                    'user_id' => $by?->id,
                    'purchase_id' => $purchase->id,
                ]);
            }

            return $purchase;
        });
    }
}
