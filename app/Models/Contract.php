<?php

namespace App\Models;

use App\Enums\Approval;
use App\Enums\ItemKind;
use App\Models\Concerns\Audited;
use App\Support\Totals;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A maintenance contract sold to a customer for one vehicle. It is a copy
 * of the plan as it stood on the day, so later changes to the plan do not
 * alter what was sold.
 */
class Contract extends Model
{
    use Audited;

    /** @var list<string> */
    protected array $auditExcept = ['number'];

    public function auditLabel(): string
    {
        return "Contract {$this->number}";
    }

    /**
     * A contract ending within this many days is flagged for renewal.
     */
    public const RENEWAL_DAYS = 30;

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'covers_parts' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Contract $contract) {
            $contract->number = sprintf('%s-%05d', config('garage.contract_prefix'), $contract->id);
            $contract->saveQuietly();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ContractPlan::class, 'contract_plan_id');
    }

    public function soldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function services(): HasMany
    {
        return $this->hasMany(ContractService::class)->orderBy('name');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    /**
     * The estimate lines this contract has covered.
     */
    public function uses(): HasManyThrough
    {
        return $this->hasManyThrough(JobCardItem::class, ContractService::class)->orderBy('job_card_items.id');
    }

    /**
     * Running today: started, not ended and not cancelled.
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', today())
            ->whereDate('ends_on', '>=', today());
    }

    public function scopeEndingSoon(Builder $query): void
    {
        $query->active()->whereDate('ends_on', '<=', today()->addDays(self::RENEWAL_DAYS));
    }

    /**
     * Sell a plan for a vehicle from the given day.
     */
    public static function sell(ContractPlan $plan, Vehicle $vehicle, CarbonInterface $from, ?User $by = null, ?string $notes = null): self
    {
        $plan->loadMissing('services');

        $totals = Totals::of([(object) ['total' => $plan->price, 'taxable' => $plan->taxable]]);

        return DB::transaction(function () use ($plan, $vehicle, $from, $by, $notes, $totals) {
            $contract = new self;
            $contract->forceFill([
                'name' => $plan->name,
                'starts_on' => $from->toDateString(),
                'ends_on' => $from->copy()->addMonthsNoOverflow($plan->months)->subDay()->toDateString(),
                'price' => $totals->total - $totals->tax,
                'tax' => $totals->tax,
                'total' => $totals->total,
                'covers_parts' => $plan->covers_parts,
                'notes' => $notes,
            ]);
            $contract->plan()->associate($plan);
            $contract->vehicle()->associate($vehicle);
            $contract->customer()->associate($vehicle->customer_id);
            $contract->soldBy()->associate($by);
            $contract->save();

            foreach ($plan->services as $service) {
                $contract->services()->create([
                    'service_id' => $service->id,
                    'name' => $service->name,
                    'quantity' => $service->pivot->quantity,
                ]);
            }

            return $contract;
        });
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isActive(): bool
    {
        return ! $this->isCancelled()
            && $this->starts_on->lte(today())
            && $this->ends_on->gte(today());
    }

    public function hasEnded(): bool
    {
        return ! $this->isCancelled() && $this->ends_on->lt(today());
    }

    public function endsSoon(): bool
    {
        return $this->isActive() && $this->ends_on->lte(today()->addDays(self::RENEWAL_DAYS));
    }

    public function state(): string
    {
        return match (true) {
            $this->isCancelled() => 'Cancelled',
            $this->hasEnded() => 'Ended',
            $this->starts_on->gt(today()) => 'Not started',
            default => 'Active',
        };
    }

    public function paid(): int
    {
        return (int) $this->payments->sum('amount');
    }

    public function balance(): int
    {
        return max(0, $this->total - $this->paid());
    }

    /**
     * Put a covered service on a job at no charge and count one use. The
     * parts it needs are free too when the contract covers parts.
     */
    public function cover(ContractService $covered, JobCard $jobCard, ?User $by = null): void
    {
        DB::transaction(function () use ($covered, $jobCard, $by) {
            // Counted first and only while a visit is left, so the last one
            // cannot be used twice by two clicks.
            $taken = ContractService::query()
                ->whereKey($covered->id)
                ->whereColumn('used', '<', 'quantity')
                ->increment('used');

            if ($taken === 0) {
                throw ValidationException::withMessages([
                    'contract_service_id' => "{$covered->name} has been used up on contract {$this->number}.",
                ]);
            }

            $service = $covered->service()->with('parts')->first();

            $line = $jobCard->items()->make([
                'kind' => ItemKind::Labour,
                'service_id' => $service?->id,
                'description' => "{$covered->name} (contract {$this->number})",
                'quantity' => 1,
                'hours' => $service?->hours ?: null,
                'unit_price' => 0,
                'taxable' => $service?->taxable ?? true,
            ]);
            $line->contractService()->associate($covered);
            $line->save();

            // The customer has already agreed to and paid for this work.
            $line->decide(Approval::Approved, JobCardItem::VIA_STAFF, $by);

            foreach ($service?->parts ?? [] as $part) {
                $jobCard->items()->create([
                    'kind' => ItemKind::Part,
                    'service_id' => $service->id,
                    'part_id' => $part->id,
                    'description' => $part->name.($this->covers_parts ? " (contract {$this->number})" : ''),
                    'quantity' => (float) $part->pivot->quantity,
                    'unit_price' => $this->covers_parts ? 0 : $part->sell_price,
                    'taxable' => $service->taxable,
                ]);
            }

            $covered->refresh();
        });

        $jobCard->log("{$covered->name} covered by contract {$this->number}.", $by);
    }
}
