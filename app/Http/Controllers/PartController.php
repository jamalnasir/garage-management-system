<?php

namespace App\Http\Controllers;

use App\Enums\MovementType;
use App\Http\Requests\PartRequest;
use App\Models\Part;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PartController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $low = $request->boolean('low');

        // A scanned barcode or an exact part number goes straight to the part.
        if ($scanned = Part::findByCode($request->string('q')->trim()->value())) {
            return redirect()->route('parts.show', $scanned);
        }

        $parts = Part::query()
            ->with('supplier')
            ->search($request->string('q')->trim()->value())
            ->when($low, fn ($query) => $query->lowStock())
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(40)
            ->withQueryString();

        return view('parts.index', [
            'parts' => $parts,
            'low' => $low,
            'lowCount' => Part::lowStock()->count(),
        ]);
    }

    /**
     * A sheet of barcode labels to print: several copies for one part,
     * or one each for the parts a search finds.
     */
    public function labels(Request $request): View
    {
        $validated = $request->validate([
            'part' => ['nullable', 'integer'],
            'copies' => ['nullable', 'integer', 'min:1', 'max:60'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        if (isset($validated['part'])) {
            $part = Part::findOrFail($validated['part']);
            $parts = collect(array_fill(0, (int) ($validated['copies'] ?? 1), $part));
        } else {
            $parts = Part::query()
                ->active()
                ->search($validated['q'] ?? null)
                ->when($request->boolean('low'), fn ($query) => $query->lowStock())
                ->orderBy('location')
                ->orderBy('name')
                ->limit(300)
                ->get();
        }

        return view('parts.labels', ['parts' => $parts]);
    }

    public function create(): View
    {
        return view('parts.create', [
            'part' => new Part,
            'suppliers' => Supplier::orderBy('name')->get(),
        ]);
    }

    public function store(PartRequest $request): RedirectResponse
    {
        $validated = $request->validate([
            'opening_stock' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);

        $part = Part::create($request->part());

        if (($validated['opening_stock'] ?? 0) > 0) {
            $part->move((float) $validated['opening_stock'], MovementType::Adjustment, [
                'user_id' => $request->user()->id,
                'note' => 'Opening stock',
            ]);
        }

        return redirect()->route('parts.show', $part)->with('status', 'Part saved.');
    }

    public function show(Part $part): View
    {
        $part->load('supplier');

        return view('parts.show', [
            'part' => $part,
            'movements' => $part->movements()->with(['user', 'jobCard', 'purchase'])->paginate(25),
        ]);
    }

    public function edit(Part $part): View
    {
        return view('parts.edit', [
            'part' => $part,
            'suppliers' => Supplier::orderBy('name')->get(),
        ]);
    }

    public function update(PartRequest $request, Part $part): RedirectResponse
    {
        $part->update($request->part());

        return redirect()->route('parts.show', $part)->with('status', 'Part updated.');
    }

    /**
     * Correct the quantity on hand after a physical count.
     */
    public function count(Request $request, Part $part): RedirectResponse
    {
        $validated = $request->validate([
            'counted' => ['required', 'numeric', 'min:0', 'max:999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $difference = round((float) $validated['counted'] - $part->on_hand, 2);

        if ($difference == 0) {
            return back()->with('status', 'The count matches the record. Nothing changed.');
        }

        $part->move($difference, MovementType::Adjustment, [
            'user_id' => $request->user()->id,
            'note' => $validated['note'] ?? null,
        ]);

        return redirect()->route('parts.show', $part)->with('status', 'Stock corrected.');
    }
}
