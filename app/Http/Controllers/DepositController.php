<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\JobCard;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DepositController extends Controller
{
    /**
     * Take money before the job is invoiced, for example to order a part.
     * It is held against the job card and comes off the invoice later.
     */
    public function store(Request $request, JobCard $jobCard): RedirectResponse
    {
        if ($jobCard->invoice) {
            return redirect()
                ->route('invoices.show', $jobCard->invoice)
                ->with('status', 'This job is already invoiced. Record the payment on the invoice.');
        }

        $validated = $request->validateWithBag('deposit', [
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->except(PaymentMethod::Online)],
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        $amount = Money::fromInput($validated['amount']);

        $jobCard->deposits()->create([
            'job_card_id' => $jobCard->id,
            'amount' => $amount,
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
            'paid_at' => now(),
            'received_by' => $request->user()->id,
        ]);

        $jobCard->log('Deposit of '.Money::format($amount).' received.', $request->user());

        return redirect()
            ->to(route('job-cards.show', $jobCard).'#estimate')
            ->with('status', 'Deposit of '.Money::format($amount).' recorded.');
    }
}
