<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_can_export_and_unknown_datasets_are_not_found(): void
    {
        $this->actingAs(User::factory()->create())->get('/reports/export/sales')->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get('/reports/export/everything')->assertNotFound();
    }

    public function test_the_sales_export_lists_invoices_and_credit_notes(): void
    {
        config(['garage.tax_rate' => 10]);

        $customer = Customer::factory()->create(['name' => 'Harbour Taxis', 'tax_number' => 'TRN-9']);
        $jobCard = JobCard::factory()->for(Vehicle::factory()->for($customer)->state(['registration' => 'ABC1234']))->create(['customer_id' => $customer->id]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 10000]);
        $invoice = Invoice::issueFor($jobCard);

        $owner = User::factory()->owner()->create();
        $this->actingAs($owner)->post("/invoices/{$invoice->number}/credit-notes", ['amount' => '11', 'reason' => 'Goodwill']);

        $rows = $this->csv($this->actingAs($owner)->get('/reports/export/sales?period=today'));

        $this->assertSame('Type', $rows[0][0]);
        $this->assertSame(['Invoice', $invoice->number, today()->toDateString(), today()->toDateString(), 'Harbour Taxis', 'TRN-9', 'ABC1234', '100.00', '10.00', '110.00', '', ''], $rows[1]);
        $this->assertSame('Credit note', $rows[2][0]);
        $this->assertSame(['-10.00', '-1.00', '-11.00', $invoice->number, 'Goodwill'], array_slice($rows[2], 7));
    }

    public function test_payments_purchases_and_expenses_export_for_the_chosen_period(): void
    {
        $invoice = Invoice::issueFor(JobCardItem::factory()->labour()->approved()->create(['unit_price' => 5000])->jobCard);
        $invoice->payments()->create(['amount' => 5000, 'method' => 'card', 'reference' => 'SLIP 1', 'paid_at' => now()]);

        Purchase::receive(
            ['supplier_id' => Supplier::factory()->create(['name' => 'Northway Parts'])->id, 'reference' => 'SI-1', 'received_on' => today()->toDateString()],
            [['part_id' => Part::factory()->create()->id, 'quantity' => 2.0, 'unit_cost' => 1500]],
        );

        Expense::create(['spent_on' => today(), 'category' => 'rent', 'description' => 'Rent', 'amount' => 12000, 'tax' => 2000, 'method' => 'bank_transfer']);
        Expense::create(['spent_on' => today()->subMonths(3), 'category' => 'rent', 'description' => 'Old rent', 'amount' => 12000, 'method' => 'cash']);

        $owner = User::factory()->owner()->create();

        $payments = $this->csv($this->actingAs($owner)->get('/reports/export/payments?period=today'));
        $this->assertSame([today()->toDateString(), '50.00', 'Card', 'SLIP 1', $invoice->number], array_slice($payments[1], 0, 5));

        $purchases = $this->csv($this->actingAs($owner)->get('/reports/export/purchases?period=today'));
        $this->assertSame([today()->toDateString(), 'Northway Parts', 'SI-1', '', '30.00', '', ''], $purchases[1]);

        $response = $this->actingAs($owner)->get('/reports/export/expenses?period=month');
        $response->assertHeader('content-disposition');
        $expenses = $this->csv($response);

        $this->assertCount(2, $expenses);
        $this->assertSame([today()->toDateString(), 'Rent', 'Rent', '', '100.00', '20.00', '120.00', 'Bank transfer'], $expenses[1]);
    }

    public function test_text_that_looks_like_a_formula_is_defused(): void
    {
        Expense::create(['spent_on' => today(), 'category' => 'other', 'description' => '=HYPERLINK("http://evil.example")', 'amount' => 100, 'method' => 'cash']);

        $rows = $this->csv($this->actingAs(User::factory()->owner()->create())->get('/reports/export/expenses?period=today'));

        $this->assertStringStartsWith("'=HYPERLINK", $rows[1][2]);
    }

    /**
     * @return list<list<string>>
     */
    private function csv($response): array
    {
        $response->assertOk();

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $response->streamedContent());

        return array_map('str_getcsv', array_filter(explode("\n", $content)));
    }
}
