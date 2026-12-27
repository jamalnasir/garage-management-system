<?php

namespace Tests\Feature;

use App\Mail\InvoiceIssued;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_approved_lines_are_invoiced(): void
    {
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->approved()->for($jobCard)->create(['quantity' => 2, 'unit_price' => 5450]);
        JobCardItem::factory()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 6000]);
        JobCardItem::factory()->declined()->for($jobCard)->create(['unit_price' => 99900]);
        JobCardItem::factory()->for($jobCard)->create(['unit_price' => 1000]);

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/invoice")
            ->assertSessionHasNoErrors();

        $invoice = Invoice::sole();

        $this->assertSame(sprintf('INV-%05d', $invoice->id), $invoice->number);
        $this->assertSame(2, $invoice->items()->count());
        $this->assertSame(16900, $invoice->subtotal);
        $this->assertSame(16900, $invoice->total);
        $this->assertTrue($invoice->customer->is($jobCard->customer));
    }

    public function test_discount_and_tax_are_applied_in_that_order(): void
    {
        config(['garage.tax_rate' => 17]);

        $item = JobCardItem::factory()->approved()->create(['quantity' => 1, 'unit_price' => 10000]);

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$item->jobCard->number}/invoice", ['discount' => '10.00'])
            ->assertSessionHasNoErrors();

        $invoice = Invoice::sole();

        $this->assertSame(1000, $invoice->discount);
        $this->assertSame(1530, $invoice->tax);
        $this->assertSame(10530, $invoice->total);
    }

    public function test_a_job_with_nothing_approved_cannot_be_invoiced(): void
    {
        $item = JobCardItem::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$item->jobCard->number}/invoice")
            ->assertSessionHasErrors('invoice');

        $this->assertSame(0, Invoice::count());
    }

    public function test_a_job_card_is_only_invoiced_once(): void
    {
        $invoice = $this->invoice();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$invoice->jobCard->number}/invoice")
            ->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame(1, Invoice::count());
    }

    public function test_an_invoice_keeps_its_lines_when_tax_settings_change_later(): void
    {
        $invoice = $this->invoice(10000);

        config(['garage.tax_rate' => 25]);

        $this->assertSame(10000, $invoice->refresh()->total);
        $this->assertSame(0.0, $invoice->tax_rate);
    }

    public function test_payments_reduce_the_balance_until_the_invoice_is_paid(): void
    {
        $invoice = $this->invoice(10000);
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post("/invoices/{$invoice->number}/payments", ['amount' => '40.00', 'method' => 'cash'])
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(6000, $invoice->balance());
        $this->assertSame('Part paid', $invoice->paymentStatus());
        $this->assertTrue($invoice->payments->sole()->receivedBy->is($advisor));

        $this->actingAs($advisor)
            ->post("/invoices/{$invoice->number}/payments", ['amount' => '60', 'method' => 'card', 'reference' => 'SLIP 4471'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($invoice->refresh()->isPaid());
    }

    public function test_a_payment_cannot_exceed_what_is_owed(): void
    {
        $invoice = $this->invoice(10000);

        $this->actingAs(User::factory()->create())
            ->post("/invoices/{$invoice->number}/payments", ['amount' => '100.01', 'method' => 'cash'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_the_money_owed_filter_hides_paid_invoices(): void
    {
        $paid = $this->invoice(5000);
        $paid->payments()->create(['amount' => 5000, 'method' => 'cash', 'paid_at' => now()]);
        $unpaid = $this->invoice(7000);
        $unpaid->payments()->create(['amount' => 2000, 'method' => 'cash', 'paid_at' => now()]);

        $this->actingAs(User::factory()->create())
            ->get('/invoices?outstanding=1')
            ->assertOk()
            ->assertViewHas('owed', 5000)
            ->assertViewHas('invoices', fn ($invoices) => $invoices->total() === 1
                && $invoices->first()->is($unpaid)
                && $invoices->first()->balance() === 5000);
    }

    public function test_only_the_owner_can_remove_a_payment_or_cancel_an_invoice(): void
    {
        $invoice = $this->invoice(5000);
        $payment = $invoice->payments()->create(['amount' => 1000, 'method' => 'cash', 'paid_at' => now()]);

        $this->actingAs(User::factory()->create())->delete("/payments/{$payment->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->delete("/invoices/{$invoice->number}")->assertForbidden();

        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->delete("/invoices/{$invoice->number}")->assertSessionHasErrors('invoice');
        $this->actingAs($owner)->delete("/payments/{$payment->id}")->assertSessionHasNoErrors();
        $this->actingAs($owner)->delete("/invoices/{$invoice->number}")->assertRedirect(route('job-cards.show', $invoice->jobCard));

        $this->assertSame(0, Invoice::count());
        $this->assertFalse($invoice->jobCard->isInvoiced());
    }

    public function test_technicians_cannot_see_invoices(): void
    {
        $invoice = $this->invoice();
        $technician = User::factory()->technician()->create();

        $this->actingAs($technician)->get('/invoices')->assertForbidden();
        $this->actingAs($technician)->get("/invoices/{$invoice->number}")->assertForbidden();
        $this->actingAs($technician)->get("/invoices/{$invoice->number}/pdf")->assertForbidden();
    }

    public function test_the_invoice_can_be_opened_as_a_pdf(): void
    {
        $invoice = $this->invoice();

        $response = $this->actingAs(User::factory()->create())->get("/invoices/{$invoice->number}/pdf");

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_the_invoice_is_emailed_with_the_pdf_attached(): void
    {
        Mail::fake();

        $customer = Customer::factory()->create(['email' => 'amina@example.com']);
        $jobCard = JobCard::factory()->for(Vehicle::factory()->for($customer))->create(['customer_id' => $customer->id]);
        JobCardItem::factory()->approved()->for($jobCard)->create();
        $invoice = Invoice::issueFor($jobCard);

        $this->actingAs(User::factory()->create())
            ->post("/invoices/{$invoice->number}/email")
            ->assertSessionHasNoErrors();

        Mail::assertSent(InvoiceIssued::class, fn (InvoiceIssued $mail) => $mail->hasTo('amina@example.com')
            && count($mail->attachments()) === 1);
    }

    public function test_invoice_pages_render(): void
    {
        $invoice = $this->invoice(10000);
        $invoice->payments()->create(['amount' => 2500, 'method' => 'bank_transfer', 'paid_at' => now()]);

        $this->actingAs(User::factory()->owner()->create());

        $this->get('/invoices')->assertOk()->assertSee($invoice->number);
        $this->get("/invoices/{$invoice->number}")->assertOk()->assertSee('Part paid')->assertSee('Bank transfer');
        $this->get("/job-cards/{$invoice->jobCard->number}")->assertOk()->assertSee("Open invoice {$invoice->number}");

        $open = JobCardItem::factory()->approved()->create();

        $this->get("/job-cards/{$open->jobCard->number}")->assertOk()->assertSee('Create invoice');
        $this->get("/job-cards/{$open->jobCard->number}/invoice/create")->assertOk()->assertSee($open->description);
        $this->get("/items/{$open->id}/edit")->assertOk();
    }

    private function invoice(int $amount = 5000): Invoice
    {
        $item = JobCardItem::factory()->approved()->create(['quantity' => 1, 'unit_price' => $amount]);

        return Invoice::issueFor($item->jobCard);
    }
}
