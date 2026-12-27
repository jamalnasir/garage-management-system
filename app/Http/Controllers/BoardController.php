<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BoardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $mine = $request->boolean('mine');

        $jobCards = JobCard::query()
            ->open()
            ->with(['vehicle', 'customer', 'technician', 'bay'])
            ->when($mine, fn ($query) => $query->where('technician_id', $request->user()->id))
            ->orderByRaw('promised_at is null')
            ->orderBy('promised_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (JobCard $jobCard) => $jobCard->status->value);

        return view('board', [
            'statuses' => JobStatus::open(),
            'jobCards' => $jobCards,
            'mine' => $mine,
            'myDay' => $request->user()->isTechnician() ? Attendance::today($request->user()) : null,
            'expectedToday' => $request->user()->can('manage-records')
                ? Appointment::query()
                    ->upcoming()
                    ->where('scheduled_at', '<', today()->addDay())
                    ->with('vehicle')
                    ->orderBy('scheduled_at')
                    ->get()
                : collect(),
        ]);
    }
}
