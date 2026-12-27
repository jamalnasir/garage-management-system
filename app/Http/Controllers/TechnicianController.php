<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\ReportPeriod;
use App\Support\TechnicianFigures;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class TechnicianController extends Controller
{
    public function index(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request);
        $skill = $request->string('skill')->trim()->value();

        $technicians = User::query()->technicians()->active()->orderBy('name')->get();
        $skills = $technicians->pluck('skills')->flatten()->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return view('technicians.index', [
            'period' => $period,
            'skill' => $skills->contains($skill) ? $skill : null,
            'skills' => $skills,
            'rows' => TechnicianFigures::for(
                $period,
                $skills->contains($skill) ? $technicians->filter->hasSkill($skill)->values() : $technicians,
            ),
            'today' => Attendance::query()->whereDate('day', today())->get()->keyBy('user_id'),
            'showMoney' => $request->user()->can('manage-staff'),
        ]);
    }

    /**
     * One technician's week: each day's attendance beside the time they
     * clocked on jobs.
     */
    public function show(Request $request, User $user): View
    {
        abort_unless($user->isTechnician(), 404);

        $week = rescue(fn () => CarbonImmutable::parse($request->input('week', 'today')), CarbonImmutable::today(), report: false)->startOfWeek();
        $end = $week->endOfWeek();

        $attendance = $user->attendances()->between($week, $end)->get()->keyBy(fn (Attendance $day) => $day->day->toDateString());

        $entries = $user->timeEntries()
            ->whereBetween('started_at', [$week, $end])
            ->with('jobCard.vehicle')
            ->orderBy('started_at')
            ->get()
            ->groupBy(fn (TimeEntry $entry) => $entry->started_at->toDateString());

        $days = collect(CarbonPeriod::create($week, '1 day', $end))->map(fn ($date) => [
            'date' => CarbonImmutable::instance($date),
            'attendance' => $attendance->get($date->toDateString()),
            'entries' => $entries->get($date->toDateString(), collect()),
        ]);

        $month = new ReportPeriod(CarbonImmutable::now()->startOfMonth(), CarbonImmutable::now()->endOfDay(), 'month');

        return view('technicians.show', [
            'technician' => $user,
            'week' => $week,
            'days' => $days,
            'totals' => $this->totals($days),
            'month' => TechnicianFigures::for($month, collect([$user]))->first(),
            'openJobs' => $user->assignedJobCards()->open()->with('vehicle')->orderBy('promised_at')->get(),
            'showMoney' => $request->user()->can('manage-staff'),
        ]);
    }

    /**
     * @param  Collection<int, array{attendance: ?Attendance, entries: Collection<int, TimeEntry>}>  $days
     * @return array{attended: int, worked: int}
     */
    private function totals(Collection $days): array
    {
        return [
            'attended' => (int) $days->sum(fn (array $day) => $day['attendance']?->minutes() ?? 0),
            'worked' => (int) $days->sum(fn (array $day) => $day['entries']->sum(fn (TimeEntry $entry) => $entry->worked())),
        ];
    }
}
