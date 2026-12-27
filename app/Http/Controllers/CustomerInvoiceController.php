<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Payments\PaymentGateway;
use App\Support\InvoicePdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use RuntimeException;

/**
 * The invoice as the customer sees it, opened from a signed link with no
 * account. From here they can download the PDF and, if the garage takes
 * online payments, pay what is owed.
 */
class CustomerInvoiceController extends Controller
{
    public function show(Invoice $invoice, PaymentGateway $gateway): View
    {
        $invoice->load(['customer', 'jobCard.vehicle', 'items', 'payments', 'creditNotes']);

        return view('invoices.customer', [
            'invoice' => $invoice,
            'canPayOnline' => $gateway->isConfigured() && $invoice->balance() > 0,
            'pdfUrl' => URL::temporarySignedRoute('customer.invoices.pdf', now()->addDays(30), $invoice),
            'payUrl' => URL::temporarySignedRoute('customer.invoices.pay', now()->addDay(), $invoice),
        ]);
    }

    public function pdf(Invoice $invoice): Response
    {
        return InvoicePdf::make($invoice)->stream("{$invoice->number}.pdf");
    }

    public function pay(Invoice $invoice, PaymentGateway $gateway): RedirectResponse
    {
        $back = self::link($invoice);

        if (! $gateway->isConfigured() || $invoice->balance() === 0) {
            return redirect()->to($back);
        }

        try {
            return redirect()->away($gateway->checkoutUrl($invoice, $back));
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->to($back)->withErrors([
                'payment' => 'Online payment is not available right now. Please pay at the garage or try again later.',
            ]);
        }
    }

    /**
     * The link put in emails and shared by the front desk.
     */
    public static function link(Invoice $invoice): string
    {
        return URL::temporarySignedRoute('customer.invoices.show', now()->addDays(60), $invoice);
    }
}
