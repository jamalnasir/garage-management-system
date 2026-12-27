<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PurchaseReturnController extends Controller
{
    /**
     * Send parts from a delivery back to the supplier: wrong, damaged or
     * not needed after all.
     */
    public function store(Request $request, Purchase $purchase): RedirectResponse
    {
        $validated = $request->validate([
            'returns' => ['required', 'array'],
            'returns.*' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:200'],
        ], messages: [
            'returns.*.numeric' => 'Quantities must be numbers.',
        ]);

        $purchase->load('items.part');

        $quantities = collect($validated['returns'])
            ->map(fn ($quantity) => round((float) $quantity, 2))
            ->filter(fn (float $quantity) => $quantity > 0)
            ->intersectByKeys($purchase->items->keyBy('id'));

        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages(['returns' => 'Enter how many of at least one part are going back.']);
        }

        foreach ($purchase->items as $item) {
            $quantity = $quantities->get($item->id, 0);

            if ($quantity > $item->returnable()) {
                throw ValidationException::withMessages([
                    'returns' => "Only {$this->plain($item->returnable())} of {$item->part->name} can go back from this delivery.",
                ]);
            }

            if ($quantity > $item->part->on_hand) {
                throw ValidationException::withMessages([
                    'returns' => "There are only {$this->plain($item->part->on_hand)} of {$item->part->name} on the shelf. The rest have been used.",
                ]);
            }
        }

        $credit = $purchase->sendBack($quantities->all(), $validated['reason'], $request->user());

        return redirect()->route('purchases.show', $purchase)->with('status', $purchase->creditDue() > 0
            ? 'Parts sent back. The supplier owes a credit of '.Money::format($purchase->creditDue()).'.'
            : 'Parts sent back and '.Money::format($credit).' taken off the bill.');
    }

    private function plain(float $quantity): string
    {
        return (string) ($quantity + 0);
    }
}
