<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentReminderController extends Controller
{
    /**
     * Send a reminder now, whatever the automatic schedule says.
     */
    public function __invoke(Request $request, Invoice $invoice): RedirectResponse
    {
        $invoice->load(['customer', 'jobCard.vehicle', 'items', 'payments', 'creditNotes']);

        $problem = match (true) {
            ! $invoice->isOverdue() => 'This invoice is not overdue, so there is nothing to chase yet.',
            blank($invoice->customer->email) => 'This customer has no email address on record.',
            default => null,
        };

        if ($problem) {
            return back()->withErrors(['invoice' => $problem]);
        }

        $invoice->sendReminder($request->user());

        return back()->with('status', "Payment reminder sent to {$invoice->customer->email}.");
    }
}
