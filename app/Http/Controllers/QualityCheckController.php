<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Models\JobCard;
use App\Models\QualityCheck;
use App\Support\Checklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QualityCheckController extends Controller
{
    public function edit(JobCard $jobCard): View
    {
        Gate::authorize('work', $jobCard);

        $jobCard->load(['vehicle', 'qualityCheck']);

        $previous = collect($jobCard->qualityCheck?->results)->pluck('result', 'label');

        return view('quality.edit', [
            'jobCard' => $jobCard,
            'points' => Checklist::quality(),
            'previous' => $previous,
        ]);
    }

    public function update(Request $request, JobCard $jobCard): RedirectResponse
    {
        Gate::authorize('work', $jobCard);

        $points = Checklist::quality();

        $validated = $request->validate([
            'results' => [$points === [] ? 'nullable' : 'required', 'array'],
            'results.*' => ['required', Rule::in([QualityCheck::OK, QualityCheck::PROBLEM, QualityCheck::NOT_APPLICABLE])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $results = collect($points)->map(fn (string $label, int $i) => [
            'label' => $label,
            'result' => $validated['results'][$i] ?? null,
        ]);

        if ($results->contains('result', null)) {
            return back()->withInput()->withErrors(['results' => 'Answer every point on the checklist.']);
        }

        $passed = ! $results->contains('result', QualityCheck::PROBLEM);

        $check = $jobCard->qualityCheck ?? (new QualityCheck)->jobCard()->associate($jobCard);
        $check->fill(['results' => $results->all(), 'notes' => $validated['notes'] ?? null]);
        $check->checkedBy()->associate($request->user());
        $check->passed_at = $passed ? now() : null;
        $check->save();

        if (! $passed) {
            $problems = $results->where('result', QualityCheck::PROBLEM)->pluck('label')->implode('; ');

            $jobCard->log("Quality check failed: {$problems}.", $request->user());
            $jobCard->moveTo(JobStatus::InProgress, $request->user());

            return redirect()
                ->route('job-cards.show', $jobCard)
                ->with('status', 'Quality check failed. The job is back in progress.');
        }

        $jobCard->log('Quality check passed.', $request->user());
        $jobCard->moveTo(JobStatus::Ready, $request->user());

        return redirect()
            ->route('job-cards.show', $jobCard)
            ->with('status', 'Quality check passed. The vehicle is ready for pickup.');
    }
}
