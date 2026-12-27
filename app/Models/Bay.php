<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\JobStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place in the workshop where one vehicle is worked on: a lift, a flat
 * bay, the alignment ramp.
 */
#[Fillable(['name', 'notes', 'is_active'])]
class Bay extends Model
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class);
    }

    /**
     * Jobs whose vehicle is taking up the bay: still being worked on, not
     * parked outside waiting for its owner.
     */
    public function occupants(): HasMany
    {
        return $this->jobCards()->whereIn('status', JobStatus::onTheFloor())->orderBy('planned_start');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class)->orderBy('name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Whatever is already planned in this bay during the given stretch,
     * described for the person trying to book it, or null when it is free.
     * Only work with both a start and a length can clash.
     */
    public function clash(CarbonInterface $start, float $hours, ?int $exceptJobCard = null, ?int $exceptAppointment = null): ?string
    {
        $end = $start->copy()->addMinutes((int) round($hours * 60));

        $job = $this->occupants()
            ->whereNotNull('planned_start')
            ->whereNotNull('planned_hours')
            ->when($exceptJobCard, fn (Builder $query) => $query->whereKeyNot($exceptJobCard))
            ->with('vehicle')
            ->get()
            ->first(fn (JobCard $job) => $job->planned_start->lt($end) && $job->plannedEnd()->gt($start));

        if ($job) {
            return "{$this->name} is taken by {$job->number} ({$job->vehicle->registration}) from {$job->planned_start->format('D j M, H:i')} to {$job->plannedEnd()->format('H:i')}.";
        }

        $appointment = $this->appointments()
            ->where('status', AppointmentStatus::Booked)
            ->whereNotNull('planned_hours')
            ->when($exceptAppointment, fn (Builder $query) => $query->whereKeyNot($exceptAppointment))
            ->with('vehicle')
            ->get()
            ->first(fn (Appointment $appointment) => $appointment->scheduled_at->lt($end) && $appointment->plannedEnd()->gt($start));

        if ($appointment) {
            return "{$this->name} is booked for {$appointment->vehicle->registration} from {$appointment->scheduled_at->format('D j M, H:i')} to {$appointment->plannedEnd()->format('H:i')}.";
        }

        return null;
    }
}
