<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Mail\EstimateReady;
use App\Messaging\CustomerUpdates;
use App\Models\EstimateRevision;
use App\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class EstimateEmailController extends Controller
{
    /**
     * Send the estimate to the customer by every route available: email
     * when there is an address, and a text when the garage has those on.
     */
    public function __invoke(Request $request, JobCard $jobCard, CustomerUpdates $updates): RedirectResponse
    {
        $jobCard->load(['customer', 'vehicle', 'items', 'inspection.items']);

        $hasEmail = filled($jobCard->customer->email);
        $canText = $updates->channel() !== null && $jobCard->customer->accepts_messages;

        $problem = match (true) {
            $jobCard->items->isEmpty() => 'Add at least one line before sending the estimate.',
            ! $hasEmail && ! $canText => 'This customer has no email address on record.',
            default => null,
        };

        if ($problem) {
            return back()->withErrors(['estimate' => $problem]);
        }

        $sentTo = [];

        if ($hasEmail) {
            Mail::to($jobCard->customer->email)->send(new EstimateReady($jobCard));

            $jobCard->log("Estimate emailed to {$jobCard->customer->email}.", $request->user());
            $sentTo[] = $jobCard->customer->email;
        }

        if ($canText && $updates->estimateReady($jobCard, EstimateReady::link($jobCard))) {
            $sentTo[] = $jobCard->customer->phone;
        }

        if ($sentTo === []) {
            return back()->withErrors(['estimate' => 'The estimate could not be sent. See the job history for the reason.']);
        }

        $revision = EstimateRevision::record($jobCard, implode(' and ', $sentTo), $request->user());

        if (in_array($jobCard->status, [JobStatus::CheckedIn, JobStatus::Diagnosing], true)) {
            $jobCard->moveTo(JobStatus::AwaitingApproval, $request->user());
        }

        return redirect()
            ->to(route('job-cards.show', $jobCard).'#estimate')
            ->with('status', 'Estimate sent to '.implode(' and ', $sentTo).". It is valid until {$revision->valid_until->format('j M Y')}.");
    }
}
