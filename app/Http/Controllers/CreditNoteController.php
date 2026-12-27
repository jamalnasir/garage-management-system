<?php

namespace App\Http\Controllers;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CreditNoteController extends Controller
{
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $validated = $request->validateWithBag('credit', [
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $amount = Money::fromInput($validated['amount']);

        if ($amount > $invoice->amountDue()) {
            return back()->withInput()->withErrors([
                'amount' => 'Only '.Money::format($invoice->amountDue()).' of this invoice is left to credit.',
            ], 'credit');
        }

        // The credit carries the same share of tax as the invoice did, so
        // the tax report comes down by the right amount.
        $share = $amount / $invoice->total;

        $creditNote = new CreditNote(['reason' => $validated['reason']]);
        $creditNote->invoice()->associate($invoice);
        $creditNote->issuedBy()->associate($request->user());
        $creditNote->amount = $amount;
        $creditNote->tax = (int) round($invoice->tax * $share);
        $creditNote->taxable = (int) round($invoice->taxable * $share);
        $creditNote->issued_at = now();
        $creditNote->save();

        $invoice->jobCard->log(
            "Credit note {$creditNote->number} for ".Money::format($amount)." issued against {$invoice->number}: {$creditNote->reason}",
            $request->user(),
        );

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', "Credit note {$creditNote->number} issued.");
    }

    public function pdf(CreditNote $creditNote): Response
    {
        $creditNote->load(['invoice.customer', 'invoice.jobCard.vehicle']);

        return Pdf::loadView('pdf.credit-note', ['creditNote' => $creditNote])
            ->setOption('enable_font_subsetting', true)
            ->stream("{$creditNote->number}.pdf");
    }
}
