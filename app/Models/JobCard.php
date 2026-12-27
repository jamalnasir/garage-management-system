<?php

namespace App\Models;

use App\Enums\Approval;
use App\Enums\ClaimStatus;
use App\Enums\JobStatus;
use App\Enums\WarrantyCause;
use App\Enums\WarrantyRecovery;
use App\Events\JobStatusChanged;
use Database\Factories\JobCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

#[Fillable(['order_number', 'technician_id', 'bay_id', 'planned_start', 'planned_hours', 'complaint', 'diagnosis', 'odometer', 'promised_at', 'fuel_level', 'damage_marks', 'check_in_notes', 'insurer_id', 'claim_number', 'excess', 'warranty_invoice_id', 'warranty_cause', 'warranty_notes', 'warranty_supplier_id', 'warranty_recovery', 'warranty_recovered', 'claim_status', 'assessor_name', 'assessor_phone', 'assessed_on', 'authorised_amount', 'authorisation_reference'])]
class JobCard extends Model
{
    /** @use HasFactory<JobCardFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => JobStatus::CheckedIn->value,
        'excess' => 0,
        'warranty_recovered' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => JobStatus::class,
            'promised_at' => 'datetime',
            'planned_start' => 'datetime',
            'planned_hours' => 'float',
            'suggested_work' => 'array',
            'damage_marks' => 'array',
            'customer_signed_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'closed_at' => 'datetime',
            'warranty_cause' => WarrantyCause::class,
            'warranty_recovery' => WarrantyRecovery::class,
            'claim_status' => ClaimStatus::class,
            'assessed_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (JobCard $jobCard) {
            $jobCard->number = sprintf('%s-%05d', config('garage.job_prefix'), $jobCard->id);
            $jobCard->saveQuietly();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function bay(): BelongsTo
    {
        return $this->belongsTo(Bay::class);
    }

    /**
     * When the planned work should be finished, if it has a start and a length.
     */
    public function plannedEnd(): ?Carbon
    {
        if ($this->planned_start === null || $this->planned_hours === null) {
            return null;
        }

        return $this->planned_start->copy()->addMinutes((int) round($this->planned_hours * 60));
    }

    /**
     * Labour hours on the estimate, leaving out lines the customer declined.
     */
    public function estimatedHours(): float
    {
        return (float) $this->items->where('approval', '!==', Approval::Declined)->sum('hours');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(JobCardEvent::class)->latest('created_at')->latest('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(JobCardItem::class)->orderBy('id');
    }

    /**
     * The invoice for the work. An insurance job also has a second one,
     * to the owner for the excess; see invoices().
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('kind', '!=', Invoice::EXCESS);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('id');
    }

    /**
     * Each version of the estimate that was sent to the customer.
     */
    public function estimateRevisions(): HasMany
    {
        return $this->hasMany(EstimateRevision::class)->orderBy('number');
    }

    public function latestEstimate(): HasOne
    {
        return $this->hasOne(EstimateRevision::class)->latestOfMany('number');
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'insurer_id');
    }

    /**
     * The earlier invoice whose work this job is putting right.
     */
    public function warrantyInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'warranty_invoice_id');
    }

    public function warrantySupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'warranty_supplier_id');
    }

    public function isWarrantyReturn(): bool
    {
        return $this->warranty_invoice_id !== null;
    }

    /**
     * What the parts used on this job cost the garage. On a warranty
     * return that is money given away unless a supplier pays it back.
     */
    public function partsCost(): int
    {
        return (int) $this->items
            ->filter(fn (JobCardItem $item) => $item->isIssued())
            ->sum(fn (JobCardItem $item) => round($item->quantity * $item->unit_cost));
    }

    /**
     * How far the approved work goes past what the insurer authorised,
     * or null when it is within it or no amount has been given.
     */
    public function overAuthorisedBy(): ?int
    {
        if ($this->authorised_amount === null) {
            return null;
        }

        $approved = (int) $this->items->where('approval', Approval::Approved)->sum->total;

        return $approved > $this->authorised_amount ? $approved - $this->authorised_amount : null;
    }

    public function isInsuranceClaim(): bool
    {
        return $this->insurer_id !== null;
    }

    /**
     * Money taken before the job is invoiced.
     */
    public function deposits(): HasMany
    {
        return $this->hasMany(Payment::class)->whereNull('invoice_id')->orderBy('paid_at');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class)->orderBy('started_at');
    }

    /**
     * Start the clock for someone on this job. A person can only work on
     * one job at a time, so anything else they had running is stopped.
     */
    public function clockOn(User $user): TimeEntry
    {
        TimeEntry::query()->running()->where('user_id', $user->id)->get()->each->stop();

        $entry = new TimeEntry;
        $entry->jobCard()->associate($this);
        $entry->user()->associate($user);
        $entry->started_at = now();
        $entry->save();

        return $entry;
    }

    public function clockOff(User $user): void
    {
        $this->timeEntries()->running()->where('user_id', $user->id)->get()->each->stop();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('id');
    }

    public function inspection(): HasOne
    {
        return $this->hasOne(Inspection::class);
    }

    public function qualityCheck(): HasOne
    {
        return $this->hasOne(QualityCheck::class);
    }

    /**
     * Fuel is recorded in quarters of a tank, the way a gauge reads.
     */
    public const FUEL_LEVELS = [0 => 'Empty', 1 => 'Quarter', 2 => 'Half', 3 => 'Three quarters', 4 => 'Full'];

    public function hasCheckInReport(): bool
    {
        return $this->fuel_level !== null
            || filled($this->damage_marks)
            || filled($this->check_in_notes)
            || $this->customer_signed_at !== null;
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', JobStatus::open());
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $query->where(function (Builder $query) use ($term) {
            $query->whereLike('number', "%{$term}%")
                ->orWhereHas('customer', fn (Builder $customers) => $customers
                    ->whereLike('name', "%{$term}%")
                    ->orWhereLike('phone', "%{$term}%"))
                ->orWhereHas('vehicle', fn (Builder $vehicles) => $vehicles
                    ->whereLike('registration', '%'.Vehicle::normalizeRegistration($term).'%'));
        });
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen()
            && $this->promised_at !== null
            && $this->promised_at->isPast();
    }

    public function moveTo(JobStatus $status, ?User $by = null): void
    {
        if ($status === $this->status) {
            return;
        }

        $from = $this->status;

        $this->status = $status;
        $this->closed_at = $status->isOpen() ? null : now();
        $this->save();

        $this->events()->create([
            'user_id' => $by?->id,
            'type' => JobCardEvent::STATUS,
            'from_status' => $from,
            'to_status' => $status,
        ]);

        if ($status === JobStatus::Delivered) {
            $this->loadMissing('vehicle')->vehicle->scheduleNextService();
        }

        JobStatusChanged::dispatch($this, $from, $status);
    }

    public function addNote(string $body, ?User $by = null): JobCardEvent
    {
        return $this->events()->create([
            'user_id' => $by?->id,
            'type' => JobCardEvent::NOTE,
            'body' => $body,
        ]);
    }

    public function log(string $body, ?User $by = null): JobCardEvent
    {
        return $this->events()->create([
            'user_id' => $by?->id,
            'type' => JobCardEvent::ACTIVITY,
            'body' => $body,
        ]);
    }

    /**
     * Once a job has been invoiced its estimate can no longer change.
     */
    public function isInvoiced(): bool
    {
        return $this->invoice()->exists();
    }
}
