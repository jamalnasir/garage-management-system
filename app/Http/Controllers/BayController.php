<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Models\Bay;
use App\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BayController extends Controller
{
    public function index(): View
    {
        return view('bays.index', [
            'bays' => Bay::query()
                ->with(['occupants.vehicle', 'occupants.technician'])
                ->withCount('equipment')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
            'withoutBay' => JobCard::query()
                ->whereIn('status', JobStatus::onTheFloor())
                ->whereNull('bay_id')
                ->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $bay = Bay::create($this->validated($request));

        return redirect()->route('bays.index')->with('status', "{$bay->name} added.");
    }

    public function edit(Bay $bay): View
    {
        return view('bays.edit', ['bay' => $bay]);
    }

    public function update(Request $request, Bay $bay): RedirectResponse
    {
        $request->merge(['is_active' => $request->boolean('is_active')]);

        $bay->update($this->validated($request, $bay));

        return redirect()->route('bays.index')->with('status', "{$bay->name} updated.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Bay $bay = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('bays', 'name')->ignore($bay)],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.unique' => 'There is already a bay with that name.',
        ]);
    }
}
