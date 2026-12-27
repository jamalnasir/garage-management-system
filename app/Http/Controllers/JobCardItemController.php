<?php

namespace App\Http\Controllers;

use App\Enums\Approval;
use App\Enums\ItemKind;
use App\Enums\MovementType;
use App\Http\Requests\JobCardItemRequest;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JobCardItemController extends Controller
{
    public function store(JobCardItemRequest $request, JobCard $jobCard): RedirectResponse
    {
        $this->ensureNotInvoiced($jobCard);

        $jobCard->items()->create($request->line());

        return $this->backToEstimate($jobCard, 'Line added to the estimate.');
    }

    public function edit(JobCardItem $item): View
    {
        $this->ensureNotInvoiced($item->jobCard);

        return view('job-cards.edit-item', [
            'parts' => Part::query()->active()->orWhere('id', $item->part_id)->orderBy('name')->get(),
            'item' => $item,
            'jobCard' => $item->jobCard,
            'kinds' => ItemKind::cases(),
        ]);
    }

    /**
     * Changing what a line costs or covers puts it back in front of the
     * customer: an earlier approval does not carry over.
     */
    public function update(JobCardItemRequest $request, JobCardItem $item): RedirectResponse
    {
        $this->ensureNotInvoiced($item->jobCard);

        $item->fill($request->line());

        if ($item->isDirty(['part_id', 'quantity'])) {
            $this->putBack($item, $request);
        }

        if ($item->isDirty(['description', 'quantity', 'unit_price'])) {
            $item->decide(Approval::Pending, JobCardItem::VIA_STAFF);
        } else {
            $item->save();
        }

        return $this->backToEstimate($item->jobCard, 'Line updated.');
    }

    public function destroy(JobCardItem $item): RedirectResponse
    {
        $this->ensureNotInvoiced($item->jobCard);

        $item->returnToStock(request()->user());
        $item->delete();

        return $this->backToEstimate($item->jobCard, 'Line removed.');
    }

    public function decide(Request $request, JobCardItem $item): RedirectResponse
    {
        $this->ensureNotInvoiced($item->jobCard);

        $validated = $request->validate([
            'approval' => ['required', Rule::enum(Approval::class)],
        ]);

        $approval = Approval::from($validated['approval']);

        $item->decide($approval, JobCardItem::VIA_STAFF, $request->user());

        if ($approval !== Approval::Pending) {
            $item->jobCard->log(
                "{$approval->label()} on the customer's behalf: {$item->description}.",
                $request->user(),
            );
        }

        return $this->backToEstimate($item->jobCard, 'Estimate updated.');
    }

    /**
     * An issued line whose part or quantity is changing goes back on the
     * shelf first, using the part and quantity it was issued with.
     */
    private function putBack(JobCardItem $item, Request $request): void
    {
        if (! $item->isIssued()) {
            return;
        }

        Part::find($item->getOriginal('part_id'))?->move(
            (float) $item->getOriginal('quantity'),
            MovementType::Return,
            ['user_id' => $request->user()->id, 'job_card_id' => $item->job_card_id],
        );

        $item->issued_at = null;
        $item->unit_cost = 0;
    }

    private function ensureNotInvoiced(JobCard $jobCard): void
    {
        abort_if($jobCard->isInvoiced(), 409, 'This job has been invoiced, so its estimate can no longer change.');
    }

    private function backToEstimate(JobCard $jobCard, string $message): RedirectResponse
    {
        return redirect()
            ->to(route('job-cards.show', $jobCard).'#estimate')
            ->with('status', $message);
    }
}
