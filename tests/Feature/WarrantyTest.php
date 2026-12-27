<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarrantyTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_invoice_carries_the_garages_warranty_period(): void
    {
        config(['garage.warranty_months' => 6]);

        $invoice = $this->invoice();

        $this->assertTrue($invoice->warranty_until->isSameDay(today()->addMonths(6)));
        $this->assertTrue($invoice->isUnderWarranty());

        $this->actingAs(User::factory()->create())
            ->get("/invoices/{$invoice->number}")
            ->assertOk()
            ->assertSee('Work guaranteed until');

        $this->travel(7)->months();

        $this->assertFalse($invoice->fresh()->isUnderWarranty());
    }

    public function test_no_warranty_is_given_when_the_period_is_zero(): void
    {
        config(['garage.warranty_months' => 0]);

        $this->assertNull($this->invoice()->warranty_until);
    }

    public function test_a_returning_vehicle_can_be_checked_in_as_a_warranty_return(): void
    {
        $earlier = $this->invoice();
        $vehicle = $earlier->jobCard->vehicle;
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->get("/job-cards/create?vehicle={$vehicle->id}")
            ->assertOk()
            ->assertSee('Warranty return')
            ->assertSee($earlier->number);

        $this->actingAs($advisor)
            ->post('/job-cards', [
                'vehicle_id' => $vehicle->id,
                'complaint' => 'Brakes squealing again.',
                'warranty_invoice_id' => $earlier->id,
            ])
            ->assertSessionHasNoErrors();

        $return = JobCard::latest('id')->first();

        $this->assertTrue($return->warrantyInvoice->is($earlier));

        $this->get("/job-cards/{$return->number}")->assertOk()->assertSee('Warranty return.')->assertSee($earlier->number);
        $this->get("/vehicles/{$vehicle->id}")->assertOk()->assertSee('Guaranteed until');
    }

    public function test_invoices_past_their_warranty_are_not_offered(): void
    {
        $earlier = $this->invoice();

        $this->travel(13)->months();

        $this->actingAs(User::factory()->create())
            ->get("/job-cards/create?vehicle={$earlier->jobCard->vehicle_id}")
            ->assertOk()
            ->assertDontSee('Warranty return');
    }

    public function test_reports_count_warranty_returns(): void
    {
        $earlier = $this->invoice();
        JobCard::factory()->for($earlier->jobCard->vehicle)->create([
            'customer_id' => $earlier->jobCard->customer_id,
            'warranty_invoice_id' => $earlier->id,
        ]);

        $this->actingAs(User::factory()->owner()->create())
            ->get('/reports?period=today')
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['warranty_returns'] === 1);
    }

    private function invoice(): Invoice
    {
        return Invoice::issueFor(JobCardItem::factory()->labour()->approved()->create()->jobCard);
    }
}
