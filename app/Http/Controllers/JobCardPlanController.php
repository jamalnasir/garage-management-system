<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlanJobCardRequest;
use App\Models\JobCard;
use Illuminate\Http\RedirectResponse;

/**
 * Sets where and when a job is worked on, from the planner.
 */
class JobCardPlanController extends Controller
{
    public function __invoke(PlanJobCardRequest $request, JobCard $jobCard): RedirectResponse
    {
        $jobCard->update($request->validated());

        return back()->with('status', $jobCard->planned_start
            ? "{$jobCard->number} planned for {$jobCard->planned_start->format('D j M, H:i')}."
            : "{$jobCard->number} updated.");
    }
}
