<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['scheduled_at', 'planned_hours', 'bay_id', 'reason', 'notes'])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => AppointmentStatus::Booked->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'scheduled_at' => 'datetime',
            'planned_hours' => 'float',
            'reminded_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function bay(): BelongsTo
    {
        return $this->belongsTo(Bay::class);
    }

    public function plannedEnd(): ?Carbon
    {
        return $this->planned_hours === null
            ? null
            : $this->scheduled_at->copy()->addMinutes((int) round($this->planned_hours * 60));
    }

    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    /**
     * Appointments still expected: booked, and not before today.
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where('status', AppointmentStatus::Booked)
            ->where('scheduled_at', '>=', today());
    }

    public function arrive(JobCard $jobCard): void
    {
        $this->status = AppointmentStatus::Arrived;
        $this->jobCard()->associate($jobCard);
        $this->save();
    }

    public function isBooked(): bool
    {
        return $this->status === AppointmentStatus::Booked;
    }

    public function isMissed(): bool
    {
        return $this->isBooked() && $this->scheduled_at->isBefore(today());
    }
}
