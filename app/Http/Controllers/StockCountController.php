<?php

namespace App\Http\Controllers;

use App\Enums\MovementType;
use App\Models\Part;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A stock take: walk the shelves, write down what is there, and let the
 * records follow. Only the parts that were counted are touched.
 */
class StockCountController extends Controller
{
    public function edit(Request $request): View
    {
        $location = $request->string('location')->trim()->value();

        return view('parts.count', [
            'location' => $location,
            'locations' => Part::query()->active()->whereNotNull('location')->distinct()->orderBy('location')->pluck('location'),
            'parts' => Part::query()
                ->active()
                ->when($location !== '', fn ($query) => $query->where('location', $location))
                ->orderByRaw('location is null')
                ->orderBy('location')
                ->orderBy('name')
                ->paginate(150)
                ->withQueryString(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'counted' => ['required', 'array'],
            'counted.*' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ], messages: [
            'counted.*.numeric' => 'Counts must be numbers.',
            'counted.*.min' => 'A count cannot be less than zero.',
        ]);

        $counts = collect($validated['counted'])->filter(fn ($count) => $count !== null && $count !== '');
        $corrected = 0;

        foreach (Part::query()->findMany($counts->keys()) as $part) {
            $difference = round((float) $counts[$part->id] - $part->on_hand, 2);

            if ($difference != 0) {
                $part->move($difference, MovementType::Adjustment, [
                    'user_id' => $request->user()->id,
                    'note' => 'Stock count',
                ]);

                $corrected++;
            }
        }

        if ($counts->isEmpty()) {
            return back()->with('status', 'No counts were entered, so nothing changed.');
        }

        $matched = $counts->count() - $corrected;

        return back()->with('status', "{$counts->count()} ".str('part')->plural($counts->count())." counted: {$corrected} corrected, {$matched} already right.");
    }
}
