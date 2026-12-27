<?php

namespace Tests\Feature;

use App\Enums\Approval;
use App\Enums\WarrantyCause;
use App\Enums\WarrantyRecovery;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarrantyRegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00');

        config(['garage.warranty_months' => 6]);
    }

    private function approveAll(JobCard $jobCard): void
    {
        $jobCard->items->each->decide(Approval::Approved, 'staff');
    }

    public function test_each_line_is_guaranteed_for_its_own_period(): void
    {
        $advisor = User::factory()->create();
        $battery = Part::factory()->stocked(5)->create(['name' => 'Battery', 'warranty_months' => 24]);
        $wipers = Part::factory()->stocked(5)->create(['name' => 'Wiper blades', 'warranty_months' => 0]);

        $fit = Service::factory()->create(['name' => 'Battery replacement', 'warranty_months' => 12]);
        $fit->parts()->attach($battery, ['quantity' => 1]);
        $plain = Service::factory()->create(['name' => 'Wheel alignment']);
        $plain->parts()->attach($wipers, ['quantity' => 1]);

        $jobCard = JobCard::factory()->create();
        $fit->addTo($jobCard);
        $plain->addTo($jobCard);
        $this->approveAll($jobCard->load('items'));

        $invoice = Invoice::issueFor($jobCard);
        $until = $invoice->items->pluck('warranty_until', 'description')->map(fn ($date) => $date?->toDateString());

        $this->assertSame('2028-03-10', $until['Battery replacement']);
        $this->assertSame('2029-03-10', $until['Battery']);
        $this->assertSame('2027-09-10', $until['Wheel alignment']);
        $this->assertNull($until['Wiper blades']);

        // The invoice as a whole is covered for as long as its longest line.
        $this->assertSame('2029-03-10', $invoice->warranty_until->toDateString());
        $this->assertTrue($invoice->hasMixedWarranty());

        $this->actingAs($advisor)->get("/invoices/{$invoice->number}")->assertOk()->assertSee('Battery until 10 Mar 2029')->assertSee('Wiper blades not guaranteed');
        $this->actingAs($advisor)->get("/invoices/{$invoice->number}/pdf")->assertOk();
    }

    public function test_an_invoice_with_one_period_keeps_the_single_sentence(): void
    {
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->count(2)->create();

        $invoice = Invoice::issueFor($jobCard);

        $this->assertFalse($invoice->hasMixedWarranty());
        $this->actingAs(User::factory()->create())->get("/invoices/{$invoice->number}")->assertOk()->assertSee('Work guaranteed until 10 Sep 2027');
    }

    public function test_the_guarantee_period_is_set_on_services_and_parts(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/services', ['name' => 'Clutch replacement', 'price' => '300', 'warranty_months' => '12', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(12, Service::sole()->warranty_months);

        $part = Part::factory()->create();

        $this->actingAs($advisor)->get("/parts/{$part->id}/edit")->assertOk()->assertSee('Guarantee in months');
        $this->actingAs($advisor)->get('/services/create')->assertOk()->assertSee('Guarantee on the labour');
    }

    public function test_the_counter_can_check_what_is_still_covered_on_a_vehicle(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['description' => 'Rear shock absorbers']);
        $invoice = Invoice::issueFor($jobCard);
        $plate = $jobCard->vehicle->registration;

        $this->actingAs($advisor)->get('/warranty?q='.urlencode($plate))->assertOk()->assertSee('Rear shock absorbers')->assertSee('until 10 Sep 2027');
        $this->actingAs($advisor)->get('/warranty?q=NOSUCHPLATE')->assertOk()->assertSee('is under warranty');

        $this->travel(7)->months();

        $this->actingAs($advisor)->get('/warranty?q='.urlencode($plate))->assertOk()->assertDontSee('Rear shock absorbers');
        $this->assertFalse($invoice->fresh()->isUnderWarranty());
    }

    public function test_a_return_records_its_cause_and_a_claim_on_the_supplier(): void
    {
        $advisor = User::factory()->create();
        $supplier = Supplier::factory()->create(['name' => 'Northway Parts']);
        $part = Part::factory()->stocked(5)->create(['cost_price' => 4000]);

        $original = JobCard::factory()->assignedTo(User::factory()->technician()->create(['name' => 'Bilal Ahmed']))->create();
        JobCardItem::factory()->labour()->approved()->for($original)->create();
        $invoice = Invoice::issueFor($original);

        $return = JobCard::factory()->create(['vehicle_id' => $original->vehicle_id, 'warranty_invoice_id' => $invoice->id]);
        $line = JobCardItem::factory()->part()->approved()->for($return)->create(['part_id' => $part->id, 'quantity' => 1, 'unit_price' => 0]);
        $line->issue();

        $this->actingAs($advisor)->get("/job-cards/{$return->number}")->assertOk()->assertSee('Why it came back')->assertSee('Northway Parts');

        // A claim needs a supplier.
        $this->actingAs($advisor)
            ->put("/job-cards/{$return->number}/warranty", ['warranty_cause' => 'part', 'warranty_recovery' => 'to_claim'])
            ->assertSessionHasErrorsIn('warranty', 'warranty_supplier_id');

        $this->actingAs($advisor)
            ->put("/job-cards/{$return->number}/warranty", ['warranty_cause' => 'part', 'warranty_notes' => 'Bearing failed', 'warranty_supplier_id' => $supplier->id, 'warranty_recovery' => 'to_claim', 'warranty_recovered' => '40'])
            ->assertSessionHasNoErrors();

        $return->refresh();

        $this->assertSame(WarrantyCause::Part, $return->warranty_cause);
        $this->assertSame(WarrantyRecovery::ToClaim, $return->warranty_recovery);
        $this->assertSame(0, $return->warranty_recovered);
        $this->assertSame(4000, $return->load('items')->partsCost());

        $this->actingAs($advisor)
            ->get('/warranty')
            ->assertOk()
            ->assertSee($return->number)
            ->assertSee('A faulty part')
            ->assertSee('Bilal Ahmed')
            ->assertSee('Claims on suppliers to chase')
            ->assertViewHas('cost', 4000)
            ->assertViewHas('toChase', fn ($jobs) => $jobs->sole()->is($return));

        // Once the supplier pays, the amount counts and the claim leaves the list.
        $this->actingAs($advisor)
            ->put("/job-cards/{$return->number}/warranty", ['warranty_cause' => 'part', 'warranty_supplier_id' => $supplier->id, 'warranty_recovery' => 'recovered', 'warranty_recovered' => '40'])
            ->assertSessionHasNoErrors();

        $this->actingAs($advisor)->get('/warranty')->assertOk()->assertViewHas('recovered', 4000)->assertViewHas('toChase', fn ($jobs) => $jobs->isEmpty());

        // A cause other than a faulty part drops the supplier claim.
        $this->actingAs($advisor)
            ->put("/job-cards/{$return->number}/warranty", ['warranty_cause' => 'workmanship', 'warranty_supplier_id' => $supplier->id, 'warranty_recovery' => 'claimed'])
            ->assertSessionHasNoErrors();

        $return->refresh();

        $this->assertNull($return->warranty_recovery);
        $this->assertNull($return->warranty_supplier_id);
    }

    public function test_only_warranty_returns_take_a_cause_and_technicians_are_kept_out(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())->put("/job-cards/{$jobCard->number}/warranty", ['warranty_cause' => 'part'])->assertNotFound();
        $this->actingAs(User::factory()->technician()->create())->get('/warranty')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/warranty?period=month')->assertOk()->assertSee('No warranty returns in this period.');
    }
}
