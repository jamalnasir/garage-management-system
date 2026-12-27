<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsuranceClaimTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_job_card_can_be_opened_as_an_insurance_claim(): void
    {
        $insurer = Customer::factory()->create(['is_insurer' => true, 'name' => 'Northern Mutual']);
        $vehicle = Vehicle::factory()->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get("/job-cards/create?vehicle={$vehicle->id}")->assertOk()->assertSee('Insurance claim');

        $this->actingAs($advisor)
            ->post('/job-cards', [
                'vehicle_id' => $vehicle->id,
                'complaint' => 'Rear-end collision damage.',
                'insurer_id' => $insurer->id,
                'claim_number' => 'CLM-88213',
                'excess' => '250.00',
            ])
            ->assertSessionHasNoErrors();

        $jobCard = JobCard::sole();

        $this->assertTrue($jobCard->insurer->is($insurer));
        $this->assertSame('CLM-88213', $jobCard->claim_number);
        $this->assertSame(25000, $jobCard->excess);

        $this->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Northern Mutual')->assertSee('CLM-88213');
        $this->get("/job-cards/{$jobCard->number}/edit")->assertOk();
    }

    public function test_only_customers_marked_as_insurers_can_be_chosen_and_the_excess_is_dropped_without_one(): void
    {
        $vehicle = Vehicle::factory()->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/job-cards', ['vehicle_id' => $vehicle->id, 'complaint' => 'x', 'insurer_id' => Customer::factory()->create()->id])
            ->assertSessionHasErrors('insurer_id');

        $this->actingAs($advisor)
            ->post('/job-cards', ['vehicle_id' => $vehicle->id, 'complaint' => 'x', 'claim_number' => 'CLM-1', 'excess' => '100'])
            ->assertSessionHasNoErrors();

        $jobCard = JobCard::sole();

        $this->assertFalse($jobCard->isInsuranceClaim());
        $this->assertNull($jobCard->claim_number);
        $this->assertSame(0, $jobCard->excess);
    }

    public function test_invoicing_a_claim_bills_the_insurer_and_the_owner_separately(): void
    {
        config(['garage.tax_rate' => 10]);

        [$jobCard, $insurer] = $this->claim(labour: 100000, excess: 25000);
        $jobCard->deposits()->create(['job_card_id' => $jobCard->id, 'amount' => 10000, 'method' => 'cash', 'paid_at' => now()]);

        $this->actingAs(User::factory()->create())
            ->get("/job-cards/{$jobCard->number}/invoice/create")
            ->assertOk()
            ->assertSee('This is an insurance job');

        $this->post("/job-cards/{$jobCard->number}/invoice")->assertSessionHasNoErrors();

        [$main, $excess] = Invoice::with(['customer', 'payments', 'creditNotes', 'jobCard'])->orderBy('id')->get();

        $this->assertSame(Invoice::INSURER, $main->kind);
        $this->assertTrue($main->customer->is($insurer));
        $this->assertSame('CLM-88213', $main->claim_number);
        $this->assertSame(110000, $main->total);
        $this->assertSame(25000, $main->excess_deducted);
        $this->assertSame(85000, $main->balance());
        $this->assertTrue($main->due_on->isSameDay(today()->addDays(30)));

        $this->assertSame(Invoice::EXCESS, $excess->kind);
        $this->assertTrue($excess->customer->is($jobCard->customer));
        $this->assertSame(25000, $excess->total);
        $this->assertSame(0, $excess->tax);
        $this->assertSame(15000, $excess->balance());
        $this->assertStringContainsString($main->number, $excess->items()->sole()->description);

        $this->assertTrue($jobCard->invoice->is($main));
        $this->assertTrue($main->sibling()->is($excess));
        $this->assertTrue($excess->sibling()->is($main));
    }

    public function test_an_excess_larger_than_the_bill_leaves_the_insurer_owing_nothing(): void
    {
        [$jobCard] = $this->claim(labour: 20000, excess: 50000);

        Invoice::issueFor($jobCard);

        [$main, $excess] = Invoice::with(['customer', 'payments', 'creditNotes', 'jobCard'])->orderBy('id')->get();

        $this->assertSame(0, $main->balance());
        $this->assertSame(20000, $excess->total);
    }

    public function test_a_claim_with_no_excess_gets_only_the_insurers_invoice(): void
    {
        [$jobCard, $insurer] = $this->claim(labour: 20000, excess: 0);

        $invoice = Invoice::issueFor($jobCard);

        $this->assertSame(1, Invoice::count());
        $this->assertTrue($invoice->customer->is($insurer));
        $this->assertNull($invoice->sibling());
    }

    public function test_reports_count_the_work_once_and_list_both_balances_as_unpaid(): void
    {
        [$jobCard] = $this->claim(labour: 100000, excess: 25000);
        Invoice::issueFor($jobCard);

        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->get('/reports?period=today')
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['sales'] === 100000 && $summary['invoices'] === 1)
            ->assertViewHas('unpaid', fn ($unpaid) => $unpaid->count() === 2 && $unpaid->sum->balance() === 100000);

        $this->actingAs($owner)->get('/invoices')->assertOk()->assertSee('Policy excess')->assertSee('Insurance claim');
    }

    public function test_both_invoices_show_the_split_and_are_cancelled_together(): void
    {
        [$jobCard] = $this->claim(labour: 100000, excess: 25000);
        Invoice::issueFor($jobCard);
        [$main, $excess] = Invoice::with(['customer', 'payments', 'creditNotes', 'jobCard'])->orderBy('id')->get();

        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);

        $this->get("/invoices/{$main->number}")->assertOk()->assertSee('Less excess paid by the owner')->assertSee($excess->number);
        $this->get("/invoices/{$excess->number}")->assertOk()->assertSee('policy excess on an insurance job')->assertSee($main->number);
        $this->get("/invoices/{$main->number}/pdf")->assertOk();
        $this->get("/invoices/{$excess->number}/pdf")->assertOk();
        $this->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee("Open excess invoice {$excess->number}");

        $this->view('pdf.invoice', ['invoice' => $main->load(['customer', 'jobCard.vehicle', 'jobCard.customer', 'items', 'payments', 'creditNotes'])])
            ->assertSee('Payable by the insurer')
            ->assertSee('claim CLM-88213');

        $excess->payments()->create(['amount' => 5000, 'method' => 'cash', 'paid_at' => now()]);
        $this->delete("/invoices/{$main->number}")->assertSessionHasErrors('invoice');
        $this->assertSame(2, Invoice::count());

        $excess->payments()->delete();
        $this->delete("/invoices/{$main->number}")->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::count());
        $this->assertFalse($jobCard->isInvoiced());
    }

    /**
     * @return array{0: JobCard, 1: Customer}
     */
    private function claim(int $labour, int $excess): array
    {
        $insurer = Customer::factory()->create(['is_insurer' => true, 'payment_terms_days' => 30]);
        $jobCard = JobCard::factory()->create(['insurer_id' => $insurer->id, 'claim_number' => 'CLM-88213', 'excess' => $excess]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => $labour]);

        return [$jobCard, $insurer];
    }
}
