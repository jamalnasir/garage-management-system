<?php

namespace App\Http\Controllers;

use App\Models\JobCard;
use App\Models\TimeEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TimeEntryController extends Controller
{
    public function store(Request $request, JobCard $jobCard): RedirectResponse
    {
        Gate::authorize('work', $jobCard);

        abort_unless($jobCard->status->isOpen(), 409, 'This job is closed.');

        $jobCard->clockOn($request->user());

        return $this->back($jobCard, 'Clock started.');
    }

    /**
     * Stop the clock. People stop their own; the front desk can stop
     * anyone's, for the technician who went home with it running.
     */
    public function update(Request $request, TimeEntry $timeEntry): RedirectResponse
    {
        abort_unless(
            $timeEntry->user_id === $request->user()->id || $request->user()->can('manage-records'),
            403,
        );

        $timeEntry->stop();

        return $this->back($timeEntry->jobCard, 'Clock stopped.');
    }

    public function destroy(TimeEntry $timeEntry): RedirectResponse
    {
        $jobCard = $timeEntry->jobCard;

        $timeEntry->delete();

        return $this->back($jobCard, 'Time entry removed.');
    }

    private function back(JobCard $jobCard, string $message): RedirectResponse
    {
        return redirect()
            ->to(route('job-cards.show', $jobCard).'#time')
            ->with('status', $message);
    }
}
