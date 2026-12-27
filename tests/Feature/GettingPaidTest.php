<?php

namespace Tests\Feature;

use App\Mail\CustomerStatement;
use App\Mail\InvoiceIssued;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Statement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GettingPaidTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deposit_is_held_on_the_job_and_comes_off_the_invoice(): void
    {
        $advisor = User::factory()->create();
        $item = JobCardItem::factory()->labour()->approved()->create(['quantity' => 1, 'unit_price' => 20000]);
        $jobCard = $item->jobCard;

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/deposits", ['amount' => '50.00', 'method' => 'cash'])
            ->assertSessionHasNoErrors();

        $deposit = $jobCard->deposits()->sole();
        $this->assertSame(5000, $deposit->amount);
        $this->assertNull($deposit->invoice_id);

        $this->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Deposits come off the invoice');

        $invoice = Invoice::issueFor($jobCard, $advisor);

        $this->assertSame(5000, $invoice->amountPaid());
        $this->assertSame(15000, $invoice->balance());
        $this->assertSame(0, $jobCard->deposits()->count());
    }

    public function test_a_deposit_on_an_invoiced_job_is_sent_to_the_invoice(): void
    {
        $invoice = $this->invoice();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$invoice->jobCard->number}/deposits", ['amount' => '10', 'method' => 'cash'])
            ->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_a_credit_note_reduces_what_is_owed_and_carries_its_share_of_tax(): void
    {
        config(['garage.tax_rate' => 10]);

        $invoice = $this->invoice(10000);
        $this->assertSame(11000, $invoice->total);

        $this->actingAs(User::factory()->owner()->create())
            ->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '22.00', 'reason' => 'Goodwill for the delay'])
            ->assertSessionHasNoErrors();

        $creditNote = CreditNote::sole();

        $this->assertSame(sprintf('CN-%05d', $creditNote->id), $creditNote->number);
        $this->assertSame(2200, $creditNote->amount);
        $this->assertSame(200, $creditNote->tax);
        $this->assertSame(2000, $creditNote->taxable);

        $invoice->refresh();
        $this->assertSame(8800, $invoice->balance());
        $this->assertSame('Unpaid', $invoice->paymentStatus());

        $this->get("/invoices/{$invoice->number}")->assertOk()->assertSee($creditNote->number)->assertSee('Goodwill for the delay');
        $this->get("/credit-notes/{$creditNote->number}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_credit_note_cannot_exceed_the_invoice_and_only_the_owner_can_issue_one(): void
    {
        $invoice = $this->invoice(10000);

        $this->actingAs(User::factory()->create())
            ->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '10', 'reason' => 'x'])
            ->assertForbidden();

        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '100.01', 'reason' => 'Too much'])
            ->assertSessionHasErrorsIn('credit', 'amount');

        $this->actingAs($owner)
            ->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '100.00', 'reason' => 'Billed in error'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Credited in full', $invoice->refresh()->paymentStatus());
        $this->assertSame(0, Invoice::outstanding()->count());

        $this->actingAs($owner)->delete("/invoices/{$invoice->number}")->assertSessionHasErrors('invoice');
    }

    public function test_crediting_a_paid_invoice_shows_a_refund_is_due(): void
    {
        $invoice = $this->invoice(10000);
        $invoice->payments()->create(['amount' => 10000, 'method' => 'card', 'paid_at' => now()]);

        $this->actingAs(User::factory()->owner()->create())
            ->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '30', 'reason' => 'Part not fitted']);

        $invoice->refresh();

        $this->assertSame(3000, $invoice->refundDue());
        $this->assertSame('Refund due', $invoice->paymentStatus());
    }

    public function test_reports_take_credit_notes_off_sales_and_tax(): void
    {
        config(['garage.tax_rate' => 10]);

        $invoice = $this->invoice(10000);
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '22', 'reason' => 'Goodwill']);

        $this->actingAs($owner)
            ->get('/reports?period=today')
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['sales'] === 8000
                && $summary['tax'] === 800
                && $summary['taxable'] === 8000
                && $summary['credited'] === 2000)
            ->assertViewHas('unpaid', fn ($unpaid) => $unpaid->sole()->balance() === 8800);
    }

    public function test_account_customers_get_a_due_date_and_become_overdue(): void
    {
        $customer = Customer::factory()->create(['payment_terms_days' => 30]);
        $jobCard = JobCard::factory()->for(Vehicle::factory()->for($customer))->create(['customer_id' => $customer->id]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['unit_price' => 9000]);

        $invoice = Invoice::issueFor($jobCard);

        $this->assertTrue($invoice->due_on->isSameDay(today()->addDays(30)));
        $this->assertFalse($invoice->isOverdue());

        $this->travel(31)->days();

        $this->assertTrue($invoice->fresh()->isOverdue());
        $this->assertSame('Overdue', $invoice->fresh()->paymentStatus());

        $statement = Statement::for($customer);
        $this->assertSame(9000, $statement->total());
        $this->assertSame(9000, $statement->overdue());
    }

    public function test_walk_in_customers_are_due_on_the_day(): void
    {
        $invoice = $this->invoice();

        $this->assertTrue($invoice->due_on->isSameDay(today()));
    }

    public function test_a_statement_lists_only_invoices_with_a_balance_and_can_be_emailed(): void
    {
        Mail::fake();

        $customer = Customer::factory()->create(['email' => 'fleet@example.com', 'payment_terms_days' => 14]);
        $owing = $this->invoice(7000, $customer);
        $paid = $this->invoice(3000, $customer);
        $paid->payments()->create(['amount' => 3000, 'method' => 'cash', 'paid_at' => now()]);

        $statement = Statement::for($customer);

        $this->assertTrue($statement->invoices->sole()->is($owing));
        $this->assertSame(7000, $statement->total());

        $this->actingAs(User::factory()->create());

        $this->get("/customers/{$customer->id}")->assertOk()->assertSee('Account customer, 14 days to pay');
        $this->get("/customers/{$customer->id}/statement")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post("/customers/{$customer->id}/statement")->assertSessionHasNoErrors();

        Mail::assertSent(CustomerStatement::class, fn (CustomerStatement $mail) => $mail->hasTo('fleet@example.com'));
    }

    public function test_a_statement_is_not_emailed_when_nothing_is_owed(): void
    {
        Mail::fake();

        $customer = Customer::factory()->create(['email' => 'fleet@example.com']);

        $this->actingAs(User::factory()->create())
            ->post("/customers/{$customer->id}/statement")
            ->assertSessionHasErrors('customer');

        Mail::assertNothingSent();
    }

    public function test_the_invoice_email_links_to_the_customers_page(): void
    {
        $customer = Customer::factory()->create(['email' => 'amina@example.com']);
        $invoice = $this->invoice(5000, $customer);

        (new InvoiceIssued($invoice))->assertSeeInHtml('your-invoice/'.$invoice->number)->assertSeeInHtml('View the invoice');
    }

    private function invoice(int $amount = 5000, ?Customer $customer = null): Invoice
    {
        $customer ??= Customer::factory()->create();
        $jobCard = JobCard::factory()->for(Vehicle::factory()->for($customer))->create(['customer_id' => $customer->id]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => $amount]);

        return Invoice::issueFor($jobCard);
    }
}
