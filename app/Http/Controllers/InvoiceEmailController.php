<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceIssued;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class InvoiceEmailController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): RedirectResponse
    {
        $invoice->load(['customer', 'jobCard.vehicle', 'items', 'payments', 'creditNotes']);

        if (blank($invoice->customer->email)) {
            return back()->withErrors(['invoice' => 'This customer has no email address on record.']);
        }

        Mail::to($invoice->customer->email)->send(new InvoiceIssued($invoice));

        $invoice->jobCard->log("Invoice {$invoice->number} emailed to {$invoice->customer->email}.", $request->user());

        return back()->with('status', "Invoice sent to {$invoice->customer->email}.");
    }
}
