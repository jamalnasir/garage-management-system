<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\JobStatus;
use App\Models\Appointment;
use App\Models\Bay;
use App\Models\JobCard;
use App\Models\User;
use App\Support\Capacity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The workshop's diary: how full each day of the week is, what is planned
 * in each bay on the chosen day, and the jobs nobody has planned yet.
 */
class PlannerController extends Controller
{
    public function __invoke(Request $request): View
    {
        $day = rescue(fn () => CarbonImmutable::parse($request->input('date', 'today')), CarbonImmutable::today(), report: false)->startOfDay();

        $jobs = JobCard::query()
            ->where('status', '!=', JobStatus::Cancelled)
            ->where(fn ($query) => $query
                ->whereBetween('planned_start', [$day, $day->endOfDay()])
                // Work that started on an earlier day and is still in a bay shows on today's sheet.
                ->when($day->isToday(), fn ($query) => $query->orWhere(fn ($query) => $query
                    ->whereIn('status', JobStatus::onTheFloor())
                    ->whereNotNull('bay_id')
                    ->where(fn ($query) => $query->whereNull('planned_start')->orWhere('planned_start', '<', $day)))))
            ->with(['vehicle', 'technician', 'items'])
            ->get();

        $appointments = Appointment::query()
            ->where('status', AppointmentStatus::Booked)
            ->whereBetween('scheduled_at', [$day, $day->endOfDay()])
            ->with(['vehicle', 'customer'])
            ->get();

        $bays = Bay::query()->active()->orderBy('name')->get();

        return view('planner', [
            'day' => $day,
            'week' => Capacity::days($day->startOfWeek(), 7),
            'technicianCount' => Capacity::technicians(),
            'bays' => $bays,
            'technicians' => User::query()->technicians()->where('is_active', true)->orderBy('name')->get(),
            'sheet' => $this->sheet($bays, $jobs, $appointments, $day),
            'unplanned' => JobCard::query()
                ->whereIn('status', JobStatus::onTheFloor())
                ->whereNull('planned_start')
                ->with(['vehicle', 'technician', 'bay', 'items'])
                ->orderByRaw('promised_at is null')
                ->orderBy('promised_at')
                ->orderBy('id')
                ->get(),
        ]);
    }

    /**
     * The day's work under each bay, earliest first, with a last group for
     * work that has no bay yet. Empty groups other than bays are left out.
     *
     * @param  Collection<int, Bay>  $bays
     * @param  Collection<int, JobCard>  $jobs
     * @param  Collection<int, Appointment>  $appointments
     * @return Collection<int, array{bay: ?Bay, entries: Collection<int, array{job: ?JobCard, appointment: ?Appointment, start: ?CarbonImmutable, end: ?CarbonImmutable, carried: bool}>}>
     */
    private function sheet(Collection $bays, Collection $jobs, Collection $appointments, CarbonImmutable $day): Collection
    {
        $entries = $jobs
            ->map(fn (JobCard $job) => [
                'bay_id' => $job->bay_id,
                'job' => $job,
                'appointment' => null,
                'start' => $job->planned_start?->toImmutable(),
                'end' => $job->plannedEnd()?->toImmutable(),
                'carried' => $job->planned_start === null || $job->planned_start->lt($day),
            ])
            ->concat($appointments->map(fn (Appointment $appointment) => [
                'bay_id' => $appointment->bay_id,
                'job' => null,
                'appointment' => $appointment,
                'start' => $appointment->scheduled_at->toImmutable(),
                'end' => $appointment->plannedEnd()?->toImmutable(),
                'carried' => false,
            ]))
            ->sortBy(fn (array $entry) => $entry['carried'] ? 0 : $entry['start']->getTimestamp())
            ->values();

        $known = $bays->modelKeys();

        return $bays
            ->map(fn (Bay $bay) => ['bay' => $bay, 'entries' => $entries->where('bay_id', $bay->id)->values()])
            ->push(['bay' => null, 'entries' => $entries->reject(fn (array $entry) => in_array($entry['bay_id'], $known, true))->values()])
            ->filter(fn (array $group) => $group['bay'] !== null || $group['entries']->isNotEmpty())
            ->values();
    }
}
