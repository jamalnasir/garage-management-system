<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $amount = Money::fromInput($validated['amount']);

        // The invoice row is held while the balance is checked and the
        // payment written, so two cashiers cannot both take the full amount.
        $recorded = DB::transaction(function () use ($invoice, $amount, $validated, $request) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if ($amount > $locked->balance()) {
                return false;
            }

            $locked->payments()->create([
                'amount' => $amount,
                'method' => $validated['method'],
                'reference' => $validated['reference'] ?? null,
                'paid_at' => $validated['paid_at'] ?? now(),
                'received_by' => $request->user()->id,
            ]);

            return true;
        });

        if (! $recorded) {
            return back()->withInput()->withErrors([
                'amount' => 'That is more than the '.Money::format($invoice->fresh()->balance()).' still owed on this invoice.',
            ]);
        }

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', Money::format($amount).' received.');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        if ($payment->contract) {
            $payment->delete();

            return redirect()->route('contracts.show', $payment->contract)->with('status', 'Payment removed.');
        }

        $invoice = $payment->invoice;

        $payment->delete();

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', 'Payment removed.');
    }
}
