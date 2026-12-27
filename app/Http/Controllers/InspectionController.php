<?php

namespace App\Http\Controllers;

use App\Enums\Rating;
use App\Models\Inspection;
use App\Models\JobCard;
use App\Models\Photo;
use App\Support\Checklist;
use App\Support\PhotoUploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InspectionController extends Controller
{
    public function store(Request $request, JobCard $jobCard): RedirectResponse
    {
        Gate::authorize('work', $jobCard);

        if (Checklist::inspection() === []) {
            return back()->withErrors(['inspection' => 'The inspection checklist is empty. The owner can add points to it in Settings.']);
        }

        $jobCard->inspection ?? Inspection::startFor($jobCard, $request->user());

        return redirect()->route('job-cards.inspection.edit', $jobCard);
    }

    public function edit(JobCard $jobCard): View
    {
        Gate::authorize('work', $jobCard);

        $inspection = $jobCard->inspection()->with('items.photos')->firstOrFail();

        return view('inspections.edit', [
            'jobCard' => $jobCard->load('vehicle'),
            'inspection' => $inspection,
            'ratings' => Rating::cases(),
        ]);
    }

    public function update(Request $request, JobCard $jobCard): RedirectResponse
    {
        Gate::authorize('work', $jobCard);

        $inspection = $jobCard->inspection()->with('items')->firstOrFail();

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.rating' => ['nullable', Rule::enum(Rating::class)],
            'items.*.note' => ['nullable', 'string', 'max:1000'],
            'items.*.photos' => ['nullable', 'array', 'max:'.PhotoUploads::MAX_PER_UPLOAD],
            'items.*.photos.*' => PhotoUploads::rules()['photos.*'],
            'finish' => ['nullable', 'boolean'],
        ]);

        foreach ($inspection->items as $item) {
            $answer = $validated['items'][$item->id] ?? null;

            if ($answer === null) {
                continue;
            }

            $item->update([
                'rating' => $answer['rating'] ?? null,
                'note' => $answer['note'] ?? null,
            ]);

            PhotoUploads::store(
                $request->file("items.{$item->id}.photos"),
                $jobCard,
                Photo::INSPECTION,
                $request->user(),
                $item->id,
            );
        }

        if (! $request->boolean('finish')) {
            return redirect()->route('job-cards.inspection.edit', $jobCard)->with('status', 'Inspection saved.');
        }

        $unrated = $inspection->items()->whereNull('rating')->count();

        if ($unrated > 0) {
            return redirect()
                ->route('job-cards.inspection.edit', $jobCard)
                ->withErrors(['inspection' => "Rate the remaining {$unrated} ".str('point')->plural($unrated).' before finishing.']);
        }

        if (! $inspection->isComplete()) {
            $inspection->completed_at = now();
            $inspection->inspectedBy()->associate($request->user());
            $inspection->save();

            $tally = $inspection->load('items')->tally();

            $jobCard->log(
                "Inspection finished: {$tally['critical']} critical, {$tally['attention']} need attention, {$tally['good']} good.",
                $request->user(),
            );
        }

        return redirect()
            ->to(route('job-cards.show', $jobCard).'#inspection')
            ->with('status', 'Inspection finished.');
    }
}
