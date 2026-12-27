<?php

namespace App\Http\Controllers;

use App\Ai\Assistant;
use App\Models\Complaint;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(Request $request): View
    {
        $all = $request->boolean('all');

        return view('complaints.index', [
            'all' => $all,
            'openCount' => Complaint::open()->count(),
            'complaints' => Complaint::query()
                ->with(['customer', 'jobCard'])
                ->when(! $all, fn ($query) => $query->open())
                ->orderByRaw('resolved_at is not null')
                ->orderBy('received_on')
                ->orderBy('id')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $validated = $request->validateWithBag('complaint', [
            'details' => ['required', 'string', 'max:4000'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'job_card_id' => ['nullable', Rule::exists('job_cards', 'id')->where('customer_id', $customer->id)],
        ], attributes: [
            'details' => 'complaint',
            'received_on' => 'date',
            'job_card_id' => 'job card',
        ]);

        $complaint = new Complaint($validated);
        $complaint->customer()->associate($customer);
        $complaint->recordedBy()->associate($request->user());
        $complaint->save();

        return redirect()->route('complaints.show', $complaint)->with('status', 'Complaint recorded.');
    }

    public function show(Complaint $complaint): View
    {
        $complaint->load(['customer', 'jobCard.vehicle', 'recordedBy', 'resolvedBy']);

        return view('complaints.show', ['complaint' => $complaint, 'assistantOn' => app(Assistant::class)->isOn()]);
    }

    /**
     * Close a complaint with what was done about it, or open it again.
     */
    public function update(Request $request, Complaint $complaint): RedirectResponse
    {
        if ($request->boolean('reopen')) {
            $complaint->reopen();

            return back()->with('status', 'Complaint opened again.');
        }

        $validated = $request->validate([
            'resolution' => ['required', 'string', 'max:4000'],
        ], attributes: ['resolution' => 'what was done']);

        $complaint->resolve($validated['resolution'], $request->user());

        return redirect()->route('complaints.show', $complaint)->with('status', 'Complaint resolved.');
    }
}
