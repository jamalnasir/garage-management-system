<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Models\JobCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class JobCardStatusController extends Controller
{
    public function __invoke(Request $request, JobCard $jobCard): JsonResponse|RedirectResponse
    {
        Gate::authorize('work', $jobCard);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(JobStatus::class)],
        ]);

        $status = JobStatus::from($validated['status']);

        if ($this->needsQualityCheckFirst($jobCard, $status)) {
            $message = 'This job needs a quality check before it can be marked ready.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->withErrors(['status' => $message]);
        }

        $jobCard->moveTo($status, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['status' => $status->value]);
        }

        return redirect()
            ->route('job-cards.show', $jobCard)
            ->with('status', "Moved to {$status->label()}.");
    }

    /**
     * Ready and Delivered are only reachable through a passed quality
     * check, unless the owner has switched that rule off. Jobs that are
     * already past the check can still be moved around.
     */
    private function needsQualityCheckFirst(JobCard $jobCard, JobStatus $status): bool
    {
        if (! config('garage.require_quality_check')) {
            return false;
        }

        if (! in_array($status, [JobStatus::Ready, JobStatus::Delivered], true)) {
            return false;
        }

        if (in_array($jobCard->status, [JobStatus::Ready, JobStatus::Delivered], true)) {
            return false;
        }

        return ! $jobCard->qualityCheck?->isPassed();
    }
}
