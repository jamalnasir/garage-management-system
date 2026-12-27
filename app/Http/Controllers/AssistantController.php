<?php

namespace App\Http\Controllers;

use App\Ai\AiException;
use App\Ai\Assistant;
use App\Models\Complaint;
use App\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The assistant's drafts and suggestions. Nothing here is sent to a
 * customer or added to a job by itself: staff accept, edit or ignore it.
 */
class AssistantController extends Controller
{
    public function __construct(private readonly Assistant $assistant) {}

    public function suggestWork(JobCard $jobCard): RedirectResponse
    {
        try {
            $jobCard->suggested_work = [...$this->assistant->suggestWork($jobCard->load('vehicle')), 'at' => now()->toDateTimeString()];
            $jobCard->save();
        } catch (AiException $e) {
            return $this->toEstimate($jobCard)->withErrors(['assistant' => $e->getMessage()]);
        }

        return $this->toEstimate($jobCard)->with('status', count($jobCard->suggested_work['services']) > 0
            ? 'The assistant suggested work from the complaint. Add what fits.'
            : 'The assistant found nothing on the price list that fits this complaint.');
    }

    public function dismissWork(JobCard $jobCard): RedirectResponse
    {
        $jobCard->suggested_work = null;
        $jobCard->save();

        return $this->toEstimate($jobCard);
    }

    public function draftSummary(JobCard $jobCard): RedirectResponse
    {
        if ($jobCard->items()->doesntExist()) {
            return $this->toEstimate($jobCard)->withErrors(['assistant' => 'Price the work first; there is nothing on the estimate to explain.']);
        }

        try {
            $draft = $this->assistant->explainEstimate($jobCard->load(['vehicle', 'items', 'inspection.items']));
        } catch (AiException $e) {
            return $this->toEstimate($jobCard)->withErrors(['assistant' => $e->getMessage()]);
        }

        return $this->toEstimate($jobCard)->with('summary_draft', $draft);
    }

    /**
     * Staff save the explanation the customer will read, whether they
     * wrote it themselves or edited a draft.
     */
    public function saveSummary(Request $request, JobCard $jobCard): RedirectResponse
    {
        $validated = $request->validate(['estimate_summary' => ['nullable', 'string', 'max:3000']]);

        $jobCard->estimate_summary = $validated['estimate_summary'] ?? null;
        $jobCard->save();

        return $this->toEstimate($jobCard)->with('status', filled($jobCard->estimate_summary)
            ? 'Saved. The customer sees this above the estimate.'
            : 'Explanation removed.');
    }

    public function draftComplaintReply(Complaint $complaint): RedirectResponse
    {
        try {
            $draft = $this->assistant->draftComplaintReply($complaint->load('jobCard.vehicle'));
        } catch (AiException $e) {
            return back()->withErrors(['assistant' => $e->getMessage()]);
        }

        // The provider never saw the name; it is put in here.
        $name = str($complaint->customer->name)->before(' ');

        return redirect()->route('complaints.show', $complaint)->with('reply_draft', str_replace('[name]', $name, $draft));
    }

    private function toEstimate(JobCard $jobCard): RedirectResponse
    {
        return redirect()->to(route('job-cards.show', $jobCard).'#estimate');
    }
}
