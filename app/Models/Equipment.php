<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A lift, compressor, diagnostic tool or anything else the workshop has
 * to keep serviced or calibrated.
 */
#[Fillable(['name', 'kind', 'serial_number', 'bay_id', 'purchased_on', 'check_interval_months', 'next_check_on', 'notes', 'is_active'])]
class Equipment extends Model
{
    /**
     * A check coming up within this many days is flagged as due soon.
     */
    public const SOON_DAYS = 14;

    /**
     * The types offered when adding equipment. Others can be typed in.
     */
    public const KINDS = [
        'Lift',
        'Jack or axle stand',
        'Compressor',
        'Diagnostic tool',
        'Wheel alignment',
        'Tyre machine',
        'Wheel balancer',
        'Air conditioning machine',
        'Battery charger or tester',
        'Welder',
        'Torque wrench',
        'Fire extinguisher',
    ];

    protected $table = 'equipment';

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'purchased_on' => 'date',
            'next_check_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function bay(): BelongsTo
    {
        return $this->belongsTo(Bay::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(EquipmentCheck::class)->latest('done_on')->latest('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * In use, and its service or calibration date has arrived.
     */
    public function scopeDue(Builder $query): void
    {
        $query->where('is_active', true)->whereDate('next_check_on', '<=', today());
    }

    public function isDue(): bool
    {
        return $this->is_active && $this->next_check_on !== null && $this->next_check_on->lte(today());
    }

    public function isDueSoon(): bool
    {
        return $this->is_active
            && $this->next_check_on !== null
            && ! $this->isDue()
            && $this->next_check_on->lte(today()->addDays(self::SOON_DAYS));
    }

    /**
     * Log a service or calibration. The next one falls due an interval
     * after this one unless a date is given.
     *
     * @param  array{done_on: string, details: string, done_by?: ?string, cost?: int, next_check_on?: ?string}  $data
     */
    public function recordCheck(array $data, ?User $by = null): EquipmentCheck
    {
        $check = new EquipmentCheck([
            'done_on' => $data['done_on'],
            'details' => $data['details'],
            'done_by' => $data['done_by'] ?? null,
            'cost' => $data['cost'] ?? 0,
        ]);
        $check->equipment()->associate($this);
        $check->recordedBy()->associate($by);
        $check->save();

        if (filled($data['next_check_on'] ?? null)) {
            $this->next_check_on = $data['next_check_on'];
        } elseif ($this->check_interval_months) {
            $this->next_check_on = Carbon::parse($data['done_on'])->addMonthsNoOverflow($this->check_interval_months);
        } else {
            $this->next_check_on = null;
        }

        $this->save();

        return $check;
    }
}
