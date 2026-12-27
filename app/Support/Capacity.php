<?php

namespace App\Support;

use App\Enums\AppointmentStatus;
use App\Enums\JobStatus;
use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\JobCard;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * How much work the workshop can take on a day, against how much is
 * planned for it. Hours available are the technicians on the books times
 * the hours each works; hours booked are the planned lengths of the
 * appointments and jobs that start that day.
 */
class Capacity
{
    public static function technicians(): int
    {
        return User::query()->technicians()->where('is_active', true)->count();
    }

    public static function isClosed(CarbonInterface $day): bool
    {
        return in_array($day->dayOfWeekIso, BookingHours::closedDays(), true);
    }

    /**
     * One row for each day in the stretch, keyed by date.
     *
     * @return Collection<string, array{date: CarbonImmutable, closed: bool, away: int, available: float, booked: float, vehicles: int, unsized: int, load: ?int}>
     */
    public static function days(CarbonImmutable $from, int $count): Collection
    {
        $from = $from->startOfDay();
        $until = $from->addDays($count);
        $technicians = self::technicians();
        $hours = (float) config('garage.workday_hours');

        // Technicians on leave or off sick take their hours with them.
        $away = Attendance::query()
            ->away()
            ->between($from, $until->subDay())
            ->whereHas('user', fn ($query) => $query->technicians()->where('is_active', true))
            ->get(['day'])
            ->countBy(fn (Attendance $attendance) => $attendance->day->toDateString());

        $work = Appointment::query()
            ->where('status', AppointmentStatus::Booked)
            ->where('scheduled_at', '>=', $from)
            ->where('scheduled_at', '<', $until)
            ->get(['scheduled_at', 'planned_hours'])
            ->map(fn (Appointment $appointment) => [$appointment->scheduled_at->toDateString(), $appointment->planned_hours])
            ->concat(JobCard::query()
                ->where('status', '!=', JobStatus::Cancelled)
                ->where('planned_start', '>=', $from)
                ->where('planned_start', '<', $until)
                ->get(['planned_start', 'planned_hours'])
                ->map(fn (JobCard $job) => [$job->planned_start->toDateString(), $job->planned_hours]))
            ->groupBy(0);

        return collect(range(0, $count - 1))->mapWithKeys(function (int $offset) use ($from, $technicians, $hours, $away, $work) {
            $date = $from->addDays($offset);
            $closed = self::isClosed($date);
            $planned = $work->get($date->toDateString(), collect());
            $absent = min($technicians, (int) ($away[$date->toDateString()] ?? 0));
            $available = $closed ? 0.0 : ($technicians - $absent) * $hours;
            $booked = (float) $planned->sum(1);

            return [$date->toDateString() => [
                'date' => $date,
                'closed' => $closed,
                'away' => $absent,
                'available' => $available,
                'booked' => $booked,
                'vehicles' => $planned->count(),
                'unsized' => $planned->whereNull(1)->count(),
                'load' => $available > 0 ? (int) round($booked / $available * 100) : null,
            ]];
        });
    }

    /**
     * 2.5 reads as "2.5", 3.0 as "3".
     */
    public static function hours(float $hours): string
    {
        return (string) (round($hours, 1) + 0);
    }
}
