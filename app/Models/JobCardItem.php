<?php

namespace App\Models;

use App\Enums\Approval;
use App\Enums\ItemKind;
use App\Enums\MovementType;
use Database\Factories\JobCardItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kind', 'part_id', 'service_id', 'description', 'quantity', 'hours', 'unit_price', 'taxable'])]
class JobCardItem extends Model
{
    /** @use HasFactory<JobCardItemFactory> */
    use HasFactory;

    public const VIA_STAFF = 'staff';

    public const VIA_CUSTOMER = 'customer';

    protected $attributes = [
        'quantity' => 1,
        'taxable' => true,
        'approval' => Approval::Pending->value,
    ];

    protected function casts(): array
    {
        return [
            'kind' => ItemKind::class,
            'approval' => Approval::class,
            'quantity' => 'float',
            'hours' => 'float',
            'taxable' => 'boolean',
            'decided_at' => 'datetime',
            'issued_at' => 'datetime',
        ];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    protected static function booted(): void
    {
        // Removing a line a contract covered gives the use back.
        static::deleted(function (JobCardItem $item) {
            if ($item->contract_service_id !== null) {
                ContractService::query()->whereKey($item->contract_service_id)->where('used', '>', 0)->decrement('used');
            }
        });
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * How long this line is guaranteed for: the part's own period on a
     * part line, the service's on labour, otherwise the garage's.
     */
    public function warrantyMonths(): int
    {
        $own = $this->part_id !== null ? $this->part?->warranty_months : $this->service?->warranty_months;

        return (int) ($own ?? config('garage.warranty_months'));
    }

    public function contractService(): BelongsTo
    {
        return $this->belongsTo(ContractService::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    protected function total(): Attribute
    {
        return Attribute::make(
            get: fn () => (int) round($this->quantity * $this->unit_price),
        );
    }

    /**
     * A declined line does not keep its part: anything already taken off
     * the shelf for it goes back.
     */
    public function decide(Approval $approval, string $via, ?User $by = null): void
    {
        $this->approval = $approval;
        $this->decided_via = $approval === Approval::Pending ? null : $via;
        $this->decided_at = $approval === Approval::Pending ? null : now();
        $this->save();

        if ($approval === Approval::Declined) {
            $this->returnToStock($by);
        }
    }

    public function isIssued(): bool
    {
        return $this->issued_at !== null;
    }

    /**
     * Take the part off the shelf for this job. The cost is fixed at this
     * moment so later price changes do not rewrite the job's margin.
     */
    public function issue(?User $by = null): void
    {
        if ($this->part_id === null || $this->isIssued() || $this->approval === Approval::Declined) {
            return;
        }

        // Claimed in one statement, so two clicks cannot take the part twice.
        $now = now();

        if (static::query()->whereKey($this->id)->whereNull('issued_at')->update(['issued_at' => $now]) === 0) {
            $this->refresh();

            return;
        }

        $this->loadMissing('part');

        $this->part->move(-$this->quantity, MovementType::Issue, [
            'user_id' => $by?->id,
            'job_card_id' => $this->job_card_id,
        ]);

        $this->issued_at = $now;
        $this->unit_cost = $this->part->cost_price;
        $this->save();
    }

    public function returnToStock(?User $by = null): void
    {
        if ($this->part_id === null || ! $this->isIssued()) {
            return;
        }

        if (static::query()->whereKey($this->id)->whereNotNull('issued_at')->update(['issued_at' => null]) === 0) {
            $this->refresh();

            return;
        }

        $this->loadMissing('part');

        $this->part->move($this->quantity, MovementType::Return, [
            'user_id' => $by?->id,
            'job_card_id' => $this->job_card_id,
        ]);

        $this->issued_at = null;
        $this->save();
    }
}
