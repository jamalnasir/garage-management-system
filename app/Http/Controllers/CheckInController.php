<?php

namespace App\Http\Controllers;

use App\Models\JobCard;
use App\Models\Photo;
use App\Support\PhotoUploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CheckInController extends Controller
{
    public function edit(JobCard $jobCard): View
    {
        $jobCard->load(['vehicle', 'customer', 'photos']);

        return view('job-cards.check-in', [
            'jobCard' => $jobCard,
            'photos' => $jobCard->photos->where('kind', Photo::CHECK_IN),
            'signature' => $jobCard->photos->firstWhere('kind', Photo::SIGNATURE),
        ]);
    }

    public function update(Request $request, JobCard $jobCard): RedirectResponse
    {
        $validated = $request->validate([
            'fuel_level' => ['nullable', Rule::in(array_keys(JobCard::FUEL_LEVELS))],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'check_in_notes' => ['nullable', 'string', 'max:2000'],
            'damage_marks' => ['nullable', 'json'],
            'signature' => ['nullable', 'string', 'starts_with:data:image/png;base64,', 'max:400000'],
            ...PhotoUploads::rules(),
        ]);

        $jobCard->fill([
            'fuel_level' => $validated['fuel_level'] ?? null,
            'odometer' => $validated['odometer'] ?? null,
            'check_in_notes' => $validated['check_in_notes'] ?? null,
            'damage_marks' => $this->marks($validated['damage_marks'] ?? null),
        ]);

        if (filled($validated['signature'] ?? null)) {
            $this->storeSignature($jobCard, $validated['signature'], $request);
        }

        $jobCard->save();

        PhotoUploads::store($request->file('photos'), $jobCard, Photo::CHECK_IN, $request->user());

        return redirect()
            ->to(route('job-cards.show', $jobCard).'#check-in')
            ->with('status', 'Check-in report saved.');
    }

    /**
     * Keep only well-formed marks: a position on the diagram, as
     * percentages, so they land in the same place at any screen size.
     *
     * @return list<array{x: float, y: float}>|null
     */
    private function marks(?string $json): ?array
    {
        $marks = collect(json_decode($json ?? '[]', true))
            ->filter(fn ($mark) => is_array($mark) && is_numeric($mark['x'] ?? null) && is_numeric($mark['y'] ?? null))
            ->map(fn (array $mark) => [
                'x' => round(min(100, max(0, (float) $mark['x'])), 1),
                'y' => round(min(100, max(0, (float) $mark['y'])), 1),
            ])
            ->take(40)
            ->values()
            ->all();

        return $marks ?: null;
    }

    private function storeSignature(JobCard $jobCard, string $dataUrl, Request $request): void
    {
        $image = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), strict: true);

        abort_if($image === false || ! str_starts_with($image, "\x89PNG"), 422, 'The signature could not be read.');

        $jobCard->photos()->where('kind', Photo::SIGNATURE)->get()->each->delete();

        $path = "job-cards/{$jobCard->id}/signature-".now()->format('YmdHis').'.png';
        Storage::disk('local')->put($path, $image);

        $jobCard->photos()->create([
            'kind' => Photo::SIGNATURE,
            'uploaded_by' => $request->user()->id,
            'path' => $path,
        ]);

        $jobCard->customer_signed_at = now();
    }
}
