<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Http\Controllers\CustomerInvoiceController;
use App\Models\Invoice;
use App\Models\JobCardItem;
use App\Payments\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_customers_invoice_page_needs_a_signed_link(): void
    {
        $invoice = $this->invoice();

        $this->get("/your-invoice/{$invoice->number}")->assertForbidden();

        $this->get(CustomerInvoiceController::link($invoice))
            ->assertOk()
            ->assertSee('Balance due')
            ->assertSee('Download PDF')
            ->assertDontSee('by card');

        $this->get(URL::temporarySignedRoute('customer.invoices.pdf', now()->addDay(), $invoice))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_pay_button_only_appears_when_stripe_is_set_up_and_money_is_owed(): void
    {
        $this->useStripe();

        $invoice = $this->invoice();

        $this->get(CustomerInvoiceController::link($invoice))->assertOk()->assertSee('by card');

        $invoice->payments()->create(['amount' => $invoice->total, 'method' => 'cash', 'paid_at' => now()]);

        $this->get(CustomerInvoiceController::link($invoice))->assertOk()->assertDontSee('by card')->assertSee('Nothing more is owed');
    }

    public function test_paying_sends_the_customer_to_stripe_for_the_balance(): void
    {
        $this->useStripe();

        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);

        $invoice = $this->invoice(12000);
        $invoice->payments()->create(['amount' => 2000, 'method' => 'cash', 'paid_at' => now()]);

        $this->post(URL::temporarySignedRoute('customer.invoices.pay', now()->addDay(), $invoice))
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Authorization', 'Bearer sk_test_123')
            && $request['mode'] === 'payment'
            && (int) $request['line_items'][0]['price_data']['unit_amount'] === 10000
            && $request['line_items'][0]['price_data']['currency'] === 'usd'
            && (int) $request['metadata']['invoice_id'] === $invoice->id);
    }

    public function test_a_stripe_failure_returns_the_customer_to_the_invoice_with_a_message(): void
    {
        $this->useStripe();

        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'Invalid API Key']], 401)]);

        $invoice = $this->invoice();

        $this->post(URL::temporarySignedRoute('customer.invoices.pay', now()->addDay(), $invoice))
            ->assertRedirect()
            ->assertSessionHasErrors('payment');
    }

    public function test_a_completed_checkout_records_the_payment_once(): void
    {
        $this->useStripe();

        $invoice = $this->invoice(12000);
        $event = $this->checkoutCompleted($invoice, 12000);

        $this->webhook($event)->assertNoContent();
        $this->webhook($event)->assertNoContent();

        $payment = $invoice->payments()->sole();

        $this->assertSame(12000, $payment->amount);
        $this->assertSame(PaymentMethod::Online, $payment->method);
        $this->assertSame('pi_123', $payment->reference);
        $this->assertTrue($invoice->refresh()->isPaid());
    }

    public function test_webhooks_with_a_bad_or_old_signature_are_rejected(): void
    {
        $this->useStripe();

        $invoice = $this->invoice();
        $payload = json_encode($this->checkoutCompleted($invoice, $invoice->total));

        $this->call('POST', '/webhooks/stripe', server: ['CONTENT_TYPE' => 'application/json'], content: $payload)
            ->assertStatus(400);

        $this->call('POST', '/webhooks/stripe', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->signature($payload, secret: 'whsec_wrong'),
        ], content: $payload)->assertStatus(400);

        $this->call('POST', '/webhooks/stripe', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->signature($payload, at: time() - 3600),
        ], content: $payload)->assertStatus(400);

        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_unpaid_or_unrelated_events_are_acknowledged_without_recording_anything(): void
    {
        $this->useStripe();

        $invoice = $this->invoice();
        $event = $this->checkoutCompleted($invoice, $invoice->total);
        $event['data']['object']['payment_status'] = 'unpaid';

        $this->webhook($event)->assertNoContent();
        $this->webhook(['type' => 'customer.created', 'data' => ['object' => ['id' => 'cus_1']]])->assertNoContent();

        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_amounts_are_converted_for_currencies_without_hundredths(): void
    {
        $this->assertSame(12345, StripeGateway::toStripeAmount(12345, 'USD'));
        $this->assertSame(123, StripeGateway::toStripeAmount(12345, 'JPY'));
        $this->assertSame(123450, StripeGateway::toStripeAmount(12345, 'KWD'));

        $this->assertSame(12300, StripeGateway::fromStripeAmount(123, 'JPY'));
        $this->assertSame(12345, StripeGateway::fromStripeAmount(123450, 'KWD'));
    }

    private function useStripe(): void
    {
        config(['services.stripe.secret' => 'sk_test_123', 'services.stripe.webhook_secret' => 'whsec_test']);
    }

    private function invoice(int $amount = 5000): Invoice
    {
        $item = JobCardItem::factory()->labour()->approved()->create(['quantity' => 1, 'unit_price' => $amount]);

        return Invoice::issueFor($item->jobCard);
    }

    private function checkoutCompleted(Invoice $invoice, int $amount): array
    {
        return [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_1',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_123',
                'amount_total' => $amount,
                'currency' => 'usd',
                'metadata' => ['invoice_id' => (string) $invoice->id],
            ]],
        ];
    }

    private function webhook(array $event): TestResponse
    {
        $payload = json_encode($event);

        return $this->call('POST', '/webhooks/stripe', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->signature($payload),
        ], content: $payload);
    }

    private function signature(string $payload, ?int $at = null, string $secret = 'whsec_test'): string
    {
        $at ??= time();

        return "t={$at},v1=".hash_hmac('sha256', "{$at}.{$payload}", $secret);
    }
}
