<?php

namespace App\Http\Controllers;

use App\Http\Requests\EquipmentRequest;
use App\Models\Bay;
use App\Models\Equipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function index(Request $request): View
    {
        $retired = $request->boolean('retired');

        return view('equipment.index', [
            'retired' => $retired,
            'retiredCount' => Equipment::query()->where('is_active', false)->count(),
            'equipment' => Equipment::query()
                ->where('is_active', ! $retired)
                ->with('bay')
                ->orderByRaw('next_check_on is null')
                ->orderBy('next_check_on')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('equipment.create', [
            'equipment' => new Equipment,
            'bays' => Bay::query()->active()->orderBy('name')->get(),
            'kinds' => $this->kinds(),
        ]);
    }

    public function store(EquipmentRequest $request): RedirectResponse
    {
        $equipment = Equipment::create($request->validated());

        return redirect()->route('equipment.show', $equipment)->with('status', "{$equipment->name} added.");
    }

    public function show(Equipment $equipment): View
    {
        $equipment->load(['bay', 'checks.recordedBy']);

        return view('equipment.show', ['equipment' => $equipment]);
    }

    public function edit(Equipment $equipment): View
    {
        return view('equipment.edit', [
            'equipment' => $equipment,
            'bays' => Bay::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $equipment->bay_id))
                ->orderBy('name')
                ->get(),
            'kinds' => $this->kinds(),
        ]);
    }

    public function update(EquipmentRequest $request, Equipment $equipment): RedirectResponse
    {
        $equipment->update($request->validated());

        return redirect()->route('equipment.show', $equipment)->with('status', "{$equipment->name} updated.");
    }

    /**
     * The standard types, plus any the garage has typed in itself.
     *
     * @return list<string>
     */
    private function kinds(): array
    {
        return Equipment::query()->whereNotNull('kind')->distinct()->pluck('kind')
            ->merge(Equipment::KINDS)
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
