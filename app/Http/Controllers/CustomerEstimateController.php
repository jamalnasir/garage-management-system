<?php

namespace App\Http\Controllers;

use App\Enums\Approval;
use App\Models\JobCard;
use App\Models\JobCardItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The page a customer opens from the estimate email. There is no account:
 * the signed link is what lets them in.
 */
class CustomerEstimateController extends Controller
{
    public function show(JobCard $jobCard): View
    {
        $jobCard->load(['vehicle', 'customer', 'items', 'inspection.items.photos', 'latestEstimate']);

        return view('estimates.show', [
            'jobCard' => $jobCard,
            'revision' => $jobCard->latestEstimate,
            'canAnswer' => $this->canAnswer($jobCard),
            'proformaUrl' => URL::temporarySignedRoute('estimates.proforma', now()->addDays(30), $jobCard),
        ]);
    }

    public function update(Request $request, JobCard $jobCard): RedirectResponse
    {
        abort_unless($this->canAnswer($jobCard), 409);

        $validated = $request->validate([
            'decisions' => ['required', 'array'],
            'decisions.*' => [Rule::in([Approval::Approved->value, Approval::Declined->value])],
        ]);

        $pending = $jobCard->items()->where('approval', Approval::Pending)->get()->keyBy('id');

        $answered = collect($validated['decisions'])
            ->intersectByKeys($pending)
            ->each(fn (string $decision, int $id) => $pending[$id]
                ->decide(Approval::from($decision), JobCardItem::VIA_CUSTOMER));

        if ($answered->isNotEmpty()) {
            $approved = $answered->filter(fn (string $decision) => $decision === Approval::Approved->value)->count();
            $declined = $answered->count() - $approved;

            $jobCard->log("Customer answered the estimate online: {$approved} approved, {$declined} declined.");
        }

        return redirect()->to($request->fullUrl())->with('status', 'Thank you. The workshop has your answer.');
    }

    /**
     * Answers are taken while the job is open, not yet invoiced, and the
     * prices that were sent still hold.
     */
    private function canAnswer(JobCard $jobCard): bool
    {
        return ! $jobCard->isInvoiced()
            && $jobCard->status->isOpen()
            && ! $jobCard->latestEstimate?->isExpired();
    }
}
