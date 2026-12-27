<?php

namespace App\Http\Controllers;

use App\Enums\ClaimStatus;
use App\Models\JobCard;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Where an insurance claim stands with the insurer: who assessed the
 * damage and how much work they have agreed to pay for.
 */
class ClaimController extends Controller
{
    public function update(Request $request, JobCard $jobCard): RedirectResponse
    {
        abort_unless($jobCard->isInsuranceClaim(), 404);

        $validated = $request->validateWithBag('claim', [
            'claim_status' => ['required', Rule::enum(ClaimStatus::class)],
            'assessor_name' => ['nullable', 'string', 'max:255'],
            'assessor_phone' => ['nullable', 'string', 'max:30'],
            'assessed_on' => ['nullable', 'date'],
            'authorised_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999', Rule::requiredIf($request->input('claim_status') === ClaimStatus::Authorised->value)],
            'authorisation_reference' => ['nullable', 'string', 'max:60'],
        ], [
            'authorised_amount.required' => 'Enter the amount the insurer has authorised.',
        ], [
            'claim_status' => 'stage',
            'assessed_on' => 'assessment date',
        ]);

        $before = $jobCard->claim_status;

        $jobCard->update([
            ...$validated,
            'authorised_amount' => filled($validated['authorised_amount'] ?? null) ? Money::fromInput($validated['authorised_amount']) : null,
        ]);

        if ($before !== $jobCard->claim_status) {
            $jobCard->log("Insurance claim: {$jobCard->claim_status->label()}".($jobCard->authorised_amount !== null && $jobCard->claim_status === ClaimStatus::Authorised ? ' for '.Money::format($jobCard->authorised_amount) : '').'.', $request->user());
        }

        return redirect()->to(route('job-cards.show', $jobCard).'#claim')->with('status', 'Claim details saved.');
    }
}
