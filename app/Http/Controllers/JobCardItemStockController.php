<?php

namespace App\Http\Controllers;

use App\Models\JobCardItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class JobCardItemStockController extends Controller
{
    public function store(Request $request, JobCardItem $item): RedirectResponse
    {
        $this->authorizeFor($item);

        $item->issue($request->user());

        return $this->back($item, 'Part taken from stock.');
    }

    public function destroy(Request $request, JobCardItem $item): RedirectResponse
    {
        $this->authorizeFor($item);

        $item->returnToStock($request->user());

        return $this->back($item, 'Part returned to stock.');
    }

    private function authorizeFor(JobCardItem $item): void
    {
        // The stores hand parts out to any job; others only to jobs they work on.
        if (Gate::denies('manage-stock')) {
            Gate::authorize('work', $item->jobCard);
        }

        abort_if($item->part_id === null, 404);
        abort_if($item->jobCard->isInvoiced(), 409, 'This job has been invoiced, so its parts can no longer change.');
    }

    private function back(JobCardItem $item, string $message): RedirectResponse
    {
        return redirect()
            ->to(route('job-cards.show', $item->jobCard).'#estimate')
            ->with('status', $message);
    }
}
