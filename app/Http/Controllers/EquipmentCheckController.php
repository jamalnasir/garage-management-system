<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EquipmentCheckController extends Controller
{
    public function store(Request $request, Equipment $equipment): RedirectResponse
    {
        $validated = $request->validate([
            'done_on' => ['required', 'date', 'before_or_equal:today'],
            'details' => ['required', 'string', 'max:255'],
            'done_by' => ['nullable', 'string', 'max:100'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'next_check_on' => ['nullable', 'date', 'after:done_on'],
        ], attributes: [
            'done_on' => 'date',
            'details' => 'what was done',
            'done_by' => 'who did it',
            'next_check_on' => 'next due date',
        ]);

        $equipment->recordCheck([
            ...$validated,
            'cost' => Money::fromInput($validated['cost'] ?? 0),
        ], $request->user());

        return redirect()->route('equipment.show', $equipment)->with('status', $equipment->next_check_on
            ? "Recorded. Next due {$equipment->next_check_on->format('j M Y')}."
            : 'Recorded. No next date is set.');
    }
}
