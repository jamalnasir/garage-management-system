<?php

namespace App\Payments;

use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Stripe Checkout: the customer pays on a page hosted by Stripe, and
 * Stripe then tells us through a webhook. Card details never touch this
 * application.
 */
class StripeGateway implements PaymentGateway
{
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret')) && filled(config('services.stripe.webhook_secret'));
    }

    public function checkoutUrl(Invoice $invoice, string $returnUrl): string
    {
        $currency = config('garage.currency');

        $response = Http::withToken(config('services.stripe.secret'))
            ->asForm()
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => $returnUrl,
                'cancel_url' => $returnUrl,
                'client_reference_id' => $invoice->number,
                'metadata' => ['invoice_id' => $invoice->id],
                'payment_intent_data' => ['description' => "Invoice {$invoice->number}"],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($currency),
                        'unit_amount' => self::toStripeAmount($invoice->balance(), $currency),
                        'product_data' => ['name' => config('garage.name').", invoice {$invoice->number}"],
                    ],
                ]],
            ]);

        if ($response->failed() || blank($response->json('url'))) {
            throw new RuntimeException('Stripe did not start the payment: '.$response->json('error.message', 'no reason given'));
        }

        return $response->json('url');
    }

    /**
     * We keep every amount in hundredths. Stripe wants the currency's own
     * smallest unit, which for a few currencies is not hundredths.
     */
    public static function toStripeAmount(int $amount, string $currency): int
    {
        return match (true) {
            in_array($currency, self::ZERO_DECIMAL, true) => (int) round($amount / 100),
            in_array($currency, self::THREE_DECIMAL, true) => $amount * 10,
            default => $amount,
        };
    }

    public static function fromStripeAmount(int $amount, string $currency): int
    {
        return match (true) {
            in_array($currency, self::ZERO_DECIMAL, true) => $amount * 100,
            in_array($currency, self::THREE_DECIMAL, true) => (int) round($amount / 10),
            default => $amount,
        };
    }

    /**
     * Check that a webhook really came from Stripe: the header carries a
     * timestamp and an HMAC of "timestamp.body" made with our secret.
     */
    public static function signatureIsValid(string $payload, ?string $header, int $toleranceSeconds = 300): bool
    {
        $parts = collect(explode(',', (string) $header))
            ->map(fn (string $part) => explode('=', trim($part), 2))
            ->filter(fn (array $pair) => count($pair) === 2);

        $timestamp = $parts->firstWhere(0, 't')[1] ?? null;
        $signatures = $parts->where(0, 'v1')->pluck(1);

        if (! is_numeric($timestamp) || $signatures->isEmpty() || abs(time() - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", (string) config('services.stripe.webhook_secret'));

        return $signatures->contains(fn (string $signature) => hash_equals($expected, $signature));
    }
}
