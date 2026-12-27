<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function create(Request $request): View
    {
        return view('portal.complaint', [
            'jobs' => $request->attributes->get('customer')->jobCards()->with('vehicle')->latest()->limit(10)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = $request->attributes->get('customer');

        $validated = $request->validate([
            'details' => ['required', 'string', 'min:10', 'max:4000'],
            'job_card_id' => ['nullable', Rule::exists('job_cards', 'id')->where('customer_id', $customer->id)],
        ], attributes: [
            'details' => 'message',
            'job_card_id' => 'visit',
        ]);

        $complaint = new Complaint([...$validated, 'received_on' => today()]);
        $complaint->from_customer = true;
        $complaint->customer()->associate($customer);
        $complaint->save();

        return redirect()->route('portal.home')->with('status', 'Thank you for telling us. Someone from the garage will be in touch.');
    }
}
