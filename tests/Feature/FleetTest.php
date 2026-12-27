<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FleetTest extends TestCase
{
    use RefreshDatabase;

    private function fleet(array $attributes = []): Customer
    {
        return Customer::factory()->create(['name' => 'Northside Couriers', 'is_fleet' => true, ...$attributes]);
    }

    private function invoiced(Vehicle $vehicle, int $amount): Invoice
    {
        $jobCard = JobCard::factory()->create(['vehicle_id' => $vehicle->id]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => $amount]);

        return Invoice::issueFor($jobCard);
    }

    public function test_the_account_terms_are_set_on_the_customer_and_cleared_with_the_tick(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/customers', [
                'name' => 'Northside Couriers',
                'phone' => '0300 5550101',
                'is_fleet' => '1',
                'contact_name' => 'Asha Verma',
                'credit_limit' => '2500',
                'discount_percent' => '7.5',
                'requires_order_number' => '1',
                'payment_terms_days' => '30',
            ])
            ->assertSessionHasNoErrors();

        $fleet = Customer::sole();

        $this->assertTrue($fleet->is_fleet);
        $this->assertSame(250000, $fleet->credit_limit);
        $this->assertSame(7.5, $fleet->discount_percent);
        $this->assertTrue($fleet->requires_order_number);

        $this->actingAs($advisor)->get('/fleets')->assertOk()->assertSee('Northside Couriers')->assertSee('Asha Verma');
        $this->actingAs($advisor)->get("/customers/{$fleet->id}/edit")->assertOk()->assertSee('Asha Verma');

        $this->actingAs($advisor)
            ->put("/customers/{$fleet->id}", ['name' => 'Northside Couriers', 'phone' => '0300 5550101', 'contact_name' => 'Asha Verma', 'credit_limit' => '2500', 'discount_percent' => '7.5', 'requires_order_number' => '1'])
            ->assertSessionHasNoErrors();

        $fleet->refresh();

        $this->assertFalse($fleet->is_fleet);
        $this->assertNull($fleet->credit_limit);
        $this->assertSame(0.0, $fleet->discount_percent);
        $this->assertFalse($fleet->requires_order_number);

        $this->actingAs($advisor)->get("/fleets/{$fleet->id}")->assertNotFound();
        $this->actingAs(User::factory()->technician()->create())->get('/fleets')->assertForbidden();
    }

    public function test_fleet_vehicles_carry_a_unit_number_and_driver_and_are_found_by_unit(): void
    {
        $advisor = User::factory()->create();
        $fleet = $this->fleet();

        $this->actingAs($advisor)->get("/customers/{$fleet->id}/vehicles/create")->assertOk()->assertSee('Unit number');
        $this->actingAs($advisor)->get('/customers/'.Customer::factory()->create()->id.'/vehicles/create')->assertOk()->assertDontSee('Unit number');

        $this->actingAs($advisor)
            ->post("/customers/{$fleet->id}/vehicles", ['registration' => 'NC 0412', 'make' => 'Toyota', 'model' => 'Hiace', 'fleet_number' => 'V12', 'driver_name' => 'Omar Khalid', 'driver_phone' => '0300 5550199'])
            ->assertSessionHasNoErrors();

        $vehicle = Vehicle::sole();

        $this->assertSame('V12', $vehicle->fleet_number);
        $this->assertTrue(Vehicle::findForFrontDesk('V12')->contains($vehicle));

        $jobCard = JobCard::factory()->create(['vehicle_id' => $vehicle->id]);

        $this->actingAs($advisor)->get("/vehicles/{$vehicle->id}")->assertOk()->assertSee('Unit V12, driver Omar Khalid');
        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Unit V12, driver Omar Khalid')->assertSee('0300 5550199');
    }

    public function test_an_account_that_needs_order_numbers_cannot_be_checked_in_without_one(): void
    {
        $advisor = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['customer_id' => $this->fleet(['requires_order_number' => true])->id]);

        $this->actingAs($advisor)->get("/job-cards/create?vehicle={$vehicle->id}")->assertOk()->assertSee('order number');

        $this->actingAs($advisor)
            ->post('/job-cards', ['vehicle_id' => $vehicle->id, 'complaint' => 'Service'])
            ->assertSessionHasErrors(['order_number' => 'This account needs an order number from the customer before work starts.']);

        $this->actingAs($advisor)
            ->post('/job-cards', ['vehicle_id' => $vehicle->id, 'complaint' => 'Service', 'order_number' => 'PO-7781'])
            ->assertSessionHasNoErrors();

        $jobCard = JobCard::sole();
        $this->assertSame('PO-7781', $jobCard->order_number);

        $this->actingAs($advisor)
            ->put("/job-cards/{$jobCard->number}", ['complaint' => 'Service', 'order_number' => ''])
            ->assertSessionHasErrors('order_number');

        // The number follows the job onto the invoice.
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 5000]);
        $invoice = Invoice::issueFor($jobCard);

        $this->actingAs($advisor)->get("/invoices/{$invoice->number}")->assertOk()->assertSee('PO-7781');
        $this->actingAs($advisor)->get("/invoices/{$invoice->number}/pdf")->assertOk();

        // Other customers are never asked.
        $this->actingAs($advisor)
            ->post('/job-cards', ['vehicle_id' => Vehicle::factory()->create()->id, 'complaint' => 'Service'])
            ->assertSessionHasNoErrors();
    }

    public function test_check_in_warns_when_the_account_is_over_its_credit_limit(): void
    {
        $advisor = User::factory()->create();
        $fleet = $this->fleet(['credit_limit' => 10000]);
        $vehicle = Vehicle::factory()->create(['customer_id' => $fleet->id]);

        $this->invoiced($vehicle, 8000);

        $this->actingAs($advisor)->get("/job-cards/create?vehicle={$vehicle->id}")->assertOk()->assertDontSee('over its credit limit');

        $this->invoiced($vehicle, 6000);

        $this->assertSame(4000, $fleet->overLimitBy(14000));

        $this->actingAs($advisor)->get("/job-cards/create?vehicle={$vehicle->id}")->assertOk()->assertSee('over its credit limit');
        $this->actingAs($advisor)->get('/fleets')->assertOk()->assertSee('over');
        $this->actingAs($advisor)->get("/fleets/{$fleet->id}")->assertOk()->assertSee('Over the credit limit.');

        // It is a warning, not a block.
        $this->actingAs($advisor)->post('/job-cards', ['vehicle_id' => $vehicle->id, 'complaint' => 'Brakes'])->assertSessionHasNoErrors();
    }

    public function test_the_account_discount_is_offered_when_invoicing(): void
    {
        $advisor = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['customer_id' => $this->fleet(['discount_percent' => 10])->id]);
        $jobCard = JobCard::factory()->create(['vehicle_id' => $vehicle->id]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 20000]);

        $this->actingAs($advisor)
            ->get("/job-cards/{$jobCard->number}/invoice/create")
            ->assertOk()
            ->assertViewHas('accountDiscount', 2000)
            ->assertSee('account discount of 10%');

        $other = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($other)->create(['quantity' => 1, 'unit_price' => 20000]);

        $this->actingAs($advisor)->get("/job-cards/{$other->number}/invoice/create")->assertOk()->assertViewHas('accountDiscount', 0);
    }

    public function test_the_fleet_page_shows_each_vehicle_and_what_was_invoiced_for_it(): void
    {
        config(['garage.tax_rate' => 10, 'garage.require_quality_check' => false]);

        $advisor = User::factory()->create();
        $fleet = $this->fleet();
        $van = Vehicle::factory()->create(['customer_id' => $fleet->id, 'fleet_number' => 'V2']);
        $truck = Vehicle::factory()->create(['customer_id' => $fleet->id, 'fleet_number' => 'V1', 'driver_name' => 'Omar Khalid']);
        $idle = Vehicle::factory()->create(['customer_id' => $fleet->id]);

        $first = $this->invoiced($van, 10000);
        $first->jobCard->moveTo(JobStatus::Delivered);
        $van->forceFill(['next_service_on' => today()->subDay()])->save();
        $this->invoiced($van, 5000);
        $this->invoiced($truck, 7000);

        // Someone else's vehicle is not part of this fleet.
        $this->invoiced(Vehicle::factory()->create(), 99900);

        $response = $this->actingAs($advisor)->get("/fleets/{$fleet->id}?period=month");

        $response->assertOk()
            ->assertSee('Omar Khalid')
            ->assertSee('On the road')
            ->assertViewHas('overview', function ($overview) use ($van, $truck, $idle) {
                $rows = $overview->rows->keyBy(fn ($row) => $row['vehicle']->id);

                return $overview->rows->pluck('vehicle.id')->all() === [$truck->id, $van->id, $idle->id]
                    && $rows[$van->id]['spend'] === 15000
                    && $rows[$van->id]['visits'] === 2
                    && $rows[$van->id]['open'] !== null
                    && $rows[$van->id]['lastVisit'] !== null
                    && $rows[$truck->id]['spend'] === 7000
                    && $rows[$idle->id]['spend'] === 0
                    && $rows[$idle->id]['open'] === null
                    && $overview->spend() === 22000
                    && $overview->inWorkshop() === 2
                    && $overview->serviceDue() === 1;
            });

        $csv = $this->actingAs($advisor)->get("/fleets/{$fleet->id}/export?period=month");
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $lines = explode("\n", trim($csv->streamedContent()));

        $this->assertCount(4, $lines);
        $this->assertStringContainsString('V1', $lines[1]);
        $this->assertStringContainsString('70.00', $lines[1]);
        $this->assertStringContainsString('150.00', $lines[2]);

        $this->actingAs($advisor)->get("/customers/{$fleet->id}")->assertOk()->assertSee('Fleet overview');
    }
}
