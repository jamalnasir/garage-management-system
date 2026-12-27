<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Payments\StripeGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(
            filled(config('services.stripe.webhook_secret'))
                && StripeGateway::signatureIsValid($request->getContent(), $request->header('Stripe-Signature')),
            400,
        );

        $session = $request->input('data.object', []);

        $paid = $request->input('type') === 'checkout.session.completed'
            && ($session['payment_status'] ?? null) === 'paid';

        if (! $paid) {
            return response()->noContent();
        }

        $invoice = Invoice::find($session['metadata']['invoice_id'] ?? null);

        // Stripe repeats a webhook until it gets a 2xx, so the session id
        // is what stops one payment being recorded twice.
        if ($invoice && Payment::where('gateway_reference', $session['id'])->doesntExist()) {
            $invoice->payments()->create([
                'amount' => StripeGateway::fromStripeAmount((int) $session['amount_total'], strtoupper($session['currency'])),
                'method' => PaymentMethod::Online,
                'reference' => $session['payment_intent'] ?? null,
                'gateway_reference' => $session['id'],
                'paid_at' => now(),
            ]);

            $invoice->jobCard->log("Invoice {$invoice->number} paid online.");
        }

        return response()->noContent();
    }
}
