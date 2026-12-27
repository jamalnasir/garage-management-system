<?php

namespace App\Payments;

use App\Models\Invoice;

interface PaymentGateway
{
    /**
     * False when the garage has not set the gateway up; the pay button
     * is then left off the customer's invoice page.
     */
    public function isConfigured(): bool;

    /**
     * Where to send the customer to pay what is owed on the invoice.
     */
    public function checkoutUrl(Invoice $invoice, string $returnUrl): string;
}
