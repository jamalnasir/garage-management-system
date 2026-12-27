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

class TaxTest extends TestCase
{
    use RefreshDatabase;

    public function test_tax_is_added_on_top_of_taxable_lines_only(): void
    {
        config(['garage.tax_rate' => 10, 'garage.tax_label' => 'GST', 'garage.tax_number' => 'GST-778']);

        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 10000]);
        JobCardItem::factory()->part()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 5000, 'taxable' => false]);

        $invoice = Invoice::issueFor($jobCard);

        $this->assertSame(15000, $invoice->subtotal);
        $this->assertSame(10000, $invoice->taxable);
        $this->assertSame(1000, $invoice->tax);
        $this->assertSame(16000, $invoice->total);
        $this->assertSame(15000, $invoice->net());
        $this->assertSame('GST', $invoice->tax_label);
        $this->assertSame('GST-778', $invoice->seller_tax_number);
        $this->assertFalse($invoice->tax_inclusive);
    }

    public function test_tax_is_taken_out_of_prices_that_already_include_it(): void
    {
        config(['garage.tax_rate' => 5, 'garage.tax_inclusive' => true]);

        $item = JobCardItem::factory()->labour()->approved()->create(['quantity' => 1, 'unit_price' => 10500]);

        $invoice = Invoice::issueFor($item->jobCard);

        $this->assertSame(10500, $invoice->total);
        $this->assertSame(500, $invoice->tax);
        $this->assertSame(10000, $invoice->taxable);
        $this->assertSame(10000, $invoice->net());
        $this->assertTrue($invoice->tax_inclusive);
    }

    public function test_a_discount_is_shared_between_taxable_and_exempt_lines(): void
    {
        config(['garage.tax_rate' => 10]);

        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 8000]);
        JobCardItem::factory()->part()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 2000, 'taxable' => false]);

        $invoice = Invoice::issueFor($jobCard, discount: 1000);

        $this->assertSame(7200, $invoice->taxable);
        $this->assertSame(720, $invoice->tax);
        $this->assertSame(9720, $invoice->total);
    }

    public function test_a_line_can_be_marked_as_not_taxable_only_when_tax_is_charged(): void
    {
        $jobCard = JobCard::factory()->create();
        $advisor = User::factory()->create();
        $line = ['kind' => 'labour', 'description' => 'Inspection', 'quantity' => 1, 'unit_price' => '20'];

        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/items", $line)->assertSessionHasNoErrors();
        $this->assertTrue($jobCard->items()->get()->last()->taxable);

        config(['garage.tax_rate' => 5]);

        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/items", $line)->assertSessionHasNoErrors();
        $this->assertFalse($jobCard->items()->get()->last()->taxable);

        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/items", [...$line, 'taxable' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($jobCard->items()->get()->last()->taxable);
    }

    public function test_the_invoice_pdf_and_page_show_tax_details(): void
    {
        config([
            'garage.tax_rate' => 5,
            'garage.tax_label' => 'VAT',
            'garage.tax_inclusive' => true,
            'garage.tax_number' => '100123456700003',
            'garage.invoice_title' => 'Tax invoice',
        ]);

        $customer = Customer::factory()->create(['tax_number' => 'TRN-55501']);
        $jobCard = JobCard::factory()->for(Vehicle::factory()->for($customer))->create(['customer_id' => $customer->id]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['unit_price' => 10500]);
        $invoice = Invoice::issueFor($jobCard);

        $this->actingAs(User::factory()->create());

        $this->get("/invoices/{$invoice->number}")->assertOk()->assertSee('Includes VAT 5%');
        $this->get("/invoices/{$invoice->number}/pdf")->assertOk();

        $this->view('pdf.invoice', ['invoice' => $invoice->load(['customer', 'jobCard.vehicle', 'items', 'payments'])])
            ->assertSee('Tax invoice')
            ->assertSee('VAT registration 100123456700003')
            ->assertSee('VAT registration TRN-55501')
            ->assertSee('Includes VAT 5%');
    }

    public function test_the_report_separates_taxable_sales_exempt_sales_and_tax(): void
    {
        config(['garage.tax_rate' => 10]);

        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 10000]);
        JobCardItem::factory()->part()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 5000, 'taxable' => false]);
        Invoice::issueFor($jobCard);

        $this->actingAs(User::factory()->owner()->create())
            ->get('/reports?period=today')
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['sales'] === 15000
                && $summary['taxable'] === 10000
                && $summary['exempt'] === 5000
                && $summary['tax'] === 1000);
    }
}
