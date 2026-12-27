<?php

namespace Tests\Feature;

use App\Enums\Approval;
use App\Enums\ItemKind;
use App\Models\Contract;
use App\Models\ContractPlan;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00');
    }

    private function plan(array $attributes = []): ContractPlan
    {
        $part = Part::factory()->stocked(10)->create(['name' => 'Oil filter', 'sell_price' => 1500]);
        $oil = Service::factory()->create(['name' => 'Oil change', 'price' => 4000, 'hours' => 1]);
        $oil->parts()->attach($part, ['quantity' => 1]);
        $check = Service::factory()->create(['name' => 'Safety check', 'price' => 3000]);

        $plan = ContractPlan::create(['name' => 'One year of servicing', 'price' => 10000, 'months' => 12, ...$attributes]);
        $plan->services()->sync([$oil->id => ['quantity' => 2], $check->id => ['quantity' => 1]]);

        return $plan;
    }

    public function test_technicians_cannot_manage_contracts(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs($technician)->get('/contracts')->assertForbidden();
        $this->actingAs($technician)->get('/contract-plans')->assertForbidden();
    }

    public function test_a_plan_is_set_up_with_the_services_it_covers(): void
    {
        $advisor = User::factory()->create();
        $oil = Service::factory()->create(['name' => 'Oil change', 'price' => 4000]);
        $check = Service::factory()->create(['name' => 'Safety check', 'price' => 3000]);

        $this->actingAs($advisor)->get('/contract-plans/create')->assertOk();

        $this->actingAs($advisor)
            ->post('/contract-plans', ['name' => 'Yearly', 'price' => '100', 'months' => '12', 'is_active' => '1'])
            ->assertSessionHasErrors('services');

        $this->actingAs($advisor)
            ->post('/contract-plans', [
                'name' => 'Yearly',
                'price' => '100',
                'months' => '12',
                'is_active' => '1',
                'services' => [['service_id' => $oil->id, 'quantity' => '2'], ['service_id' => $check->id, 'quantity' => '1'], ['service_id' => '', 'quantity' => '']],
            ])
            ->assertRedirect('/contract-plans');

        $plan = ContractPlan::with('services')->sole();

        $this->assertSame(10000, $plan->price);
        $this->assertSame(11000, $plan->usualPrice());
        $this->assertSame(2, $plan->services->firstWhere('id', $oil->id)->pivot->quantity);

        $this->actingAs($advisor)->get('/contract-plans')->assertOk()->assertSee('2 × Oil change')->assertSee('Labour only');
        $this->actingAs($advisor)->get("/contract-plans/{$plan->id}/edit")->assertOk();
    }

    public function test_selling_a_contract_copies_the_plan_and_records_the_payment(): void
    {
        config(['garage.tax_rate' => 10, 'garage.tax_inclusive' => false]);

        $advisor = User::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $plan = $this->plan();

        $this->actingAs($advisor)->get("/contracts/create?vehicle={$vehicle->id}")->assertOk()->assertSee('One year of servicing');
        $this->actingAs($advisor)->get('/contracts/create')->assertRedirect('/customers');

        $this->actingAs($advisor)
            ->post('/contracts', ['vehicle_id' => $vehicle->id, 'contract_plan_id' => $plan->id, 'starts_on' => '2027-03-10', 'method' => 'card', 'reference' => 'SLIP 9'])
            ->assertRedirect('/contracts/MC-00001');

        $contract = Contract::with(['services', 'payments'])->sole();

        $this->assertSame('MC-00001', $contract->number);
        $this->assertTrue($contract->customer->is($vehicle->customer));
        $this->assertSame('2028-03-09', $contract->ends_on->toDateString());
        $this->assertSame([10000, 1000, 11000], [$contract->price, $contract->tax, $contract->total]);
        $this->assertSame(11000, $contract->paid());
        $this->assertSame(0, $contract->balance());
        $this->assertSame(['Oil change' => 2, 'Safety check' => 1], $contract->services->pluck('quantity', 'name')->all());
        $this->assertTrue($contract->isActive());

        // Changing the plan afterwards leaves the contract as it was sold.
        $plan->update(['name' => 'Renamed', 'price' => 99900]);
        $plan->services()->sync([]);

        $this->assertSame('One year of servicing', $contract->fresh()->name);
        $this->assertSame(2, $contract->services()->count());

        $this->actingAs($advisor)->get('/contracts/MC-00001')->assertOk()->assertSee('SLIP 9')->assertSee('What it covers');
        $this->actingAs($advisor)->get('/contracts')->assertOk()->assertSee('MC-00001');
        $this->actingAs($advisor)->get("/vehicles/{$vehicle->id}")->assertOk()->assertSee('MC-00001')->assertSee('3 visits left');
    }

    public function test_a_contract_sold_unpaid_is_paid_off_later(): void
    {
        $advisor = User::factory()->create();
        $contract = Contract::sell($this->plan(), Vehicle::factory()->create(), today());

        $this->assertSame(10000, $contract->load('payments')->balance());

        $this->actingAs($advisor)
            ->post("/contracts/{$contract->number}/payments", ['amount' => '150', 'method' => 'cash'])
            ->assertSessionHasErrors('amount');

        $this->actingAs($advisor)
            ->post("/contracts/{$contract->number}/payments", ['amount' => '60', 'method' => 'cash'])
            ->assertSessionHasNoErrors();

        $this->assertSame(4000, $contract->fresh()->balance());

        // Only the owner can take a payment off again.
        $payment = Payment::sole();
        $this->actingAs($advisor)->delete("/payments/{$payment->id}")->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->delete("/payments/{$payment->id}")->assertRedirect("/contracts/{$contract->number}");

        $this->assertSame(10000, $contract->fresh()->balance());
    }

    public function test_a_covered_service_goes_on_the_job_free_and_uses_one_visit(): void
    {
        $advisor = User::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $contract = Contract::sell($this->plan(), $vehicle, today());
        $oil = $contract->services()->where('name', 'Oil change')->sole();
        $jobCard = JobCard::factory()->create(['vehicle_id' => $vehicle->id]);

        $this->actingAs($advisor)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('Covered by contract')
            ->assertSee('2 of 2 left')
            ->assertSee('Parts are not covered');

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/contract-services", ['contract_service_id' => $oil->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Oil change added at no charge under contract MC-00001.');

        $labour = $jobCard->items()->where('kind', ItemKind::Labour)->sole();
        $part = $jobCard->items()->where('kind', ItemKind::Part)->sole();

        $this->assertSame('Oil change (contract MC-00001)', $labour->description);
        $this->assertSame(0, $labour->unit_price);
        $this->assertSame(Approval::Approved, $labour->approval);
        $this->assertSame(1.0, $labour->hours);
        $this->assertSame(1500, $part->unit_price);
        $this->assertSame(1, $oil->refresh()->used);

        $this->actingAs($advisor)->get("/contracts/{$contract->number}")->assertOk()->assertSee($jobCard->number);

        // Taking the line off the estimate gives the visit back.
        $this->actingAs($advisor)->delete("/items/{$labour->id}")->assertRedirect();
        $this->assertSame(0, $oil->refresh()->used);
    }

    public function test_parts_are_free_when_the_contract_covers_them_and_the_invoice_bills_nothing(): void
    {
        $vehicle = Vehicle::factory()->create();
        $contract = Contract::sell($this->plan(['covers_parts' => true]), $vehicle, today());
        $jobCard = JobCard::factory()->create(['vehicle_id' => $vehicle->id]);

        $contract->cover($contract->services()->where('name', 'Oil change')->sole(), $jobCard, User::factory()->create());

        $part = $jobCard->items()->where('kind', ItemKind::Part)->sole();
        $this->assertSame(0, $part->unit_price);
        $this->assertSame('Oil filter (contract MC-00001)', $part->description);

        $part->decide(Approval::Approved, 'staff');

        $this->assertSame(0, Invoice::issueFor($jobCard->fresh())->total);
    }

    public function test_a_contract_cannot_be_used_when_spent_ended_cancelled_or_for_another_vehicle(): void
    {
        $advisor = User::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $contract = Contract::sell($this->plan(), $vehicle, today());
        $check = $contract->services()->where('name', 'Safety check')->sole();
        $jobCard = JobCard::factory()->create(['vehicle_id' => $vehicle->id]);
        $use = fn (JobCard $on) => $this->actingAs($advisor)->post("/job-cards/{$on->number}/contract-services", ['contract_service_id' => $check->id]);

        $use(JobCard::factory()->create())->assertSessionHasErrors(['contract_service_id' => 'That contract is for a different vehicle.']);

        $use($jobCard)->assertSessionHasNoErrors();
        $use($jobCard)->assertSessionHasErrors(['contract_service_id' => 'Safety check has been used up on contract MC-00001.']);

        $check->update(['quantity' => 5]);

        $this->actingAs($advisor)->post("/contracts/{$contract->number}/cancel")->assertRedirect();
        $this->assertTrue($contract->refresh()->isCancelled());
        $use($jobCard)->assertSessionHasErrors('contract_service_id');

        $contract->forceFill(['cancelled_at' => null])->save();
        $this->travelTo('2028-03-10 09:00');

        $this->assertTrue($contract->refresh()->hasEnded());
        $use($jobCard)->assertSessionHasErrors('contract_service_id');
        $this->assertSame(1, $check->refresh()->used);

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertDontSee('Covered by contract');
    }

    public function test_contracts_ending_soon_are_flagged_for_renewal(): void
    {
        $advisor = User::factory()->create();
        $plan = $this->plan(['months' => 1]);
        $ending = Contract::sell($plan, Vehicle::factory()->create(), today()->subDays(20));
        Contract::sell($this->plan(), Vehicle::factory()->create(), today());

        $this->assertTrue($ending->endsSoon());
        $this->assertSame(1, Contract::query()->endingSoon()->count());

        $this->actingAs($advisor)->get('/')->assertOk()->assertSee('maintenance contract ends soon and could be renewed');
        $this->actingAs($advisor)
            ->get('/contracts?show=ending')
            ->assertOk()
            ->assertViewHas('contracts', fn ($contracts) => $contracts->count() === 1 && $contracts->first()->is($ending));
        $this->actingAs($advisor)->get('/contracts?show=all')->assertOk();

        // A renewal is offered from the day after the running one ends.
        $this->actingAs($advisor)
            ->get("/contracts/create?vehicle={$ending->vehicle_id}")
            ->assertOk()
            ->assertSee('already has a contract running')
            ->assertSee('value="'.$ending->ends_on->addDay()->toDateString().'"', false);
    }

    public function test_reports_show_contracts_sold_beside_sales(): void
    {
        config(['garage.tax_rate' => 10]);

        $contract = Contract::sell($this->plan(), Vehicle::factory()->create(), today());
        $contract->payments()->create(['amount' => 5000, 'method' => 'cash', 'paid_at' => now()]);
        Contract::sell($this->plan(), Vehicle::factory()->create(), today())->forceFill(['cancelled_at' => now()])->save();

        $this->actingAs(User::factory()->owner()->create())
            ->get('/reports?period=today')
            ->assertOk()
            ->assertSee('Maintenance contracts sold')
            ->assertViewHas('contracts', ['sold' => 1, 'price' => 10000, 'tax' => 1000, 'paid' => 5000])
            ->assertViewHas('summary', fn (array $summary) => $summary['sales'] === 0 && $summary['collected'] === 5000);
    }
}
