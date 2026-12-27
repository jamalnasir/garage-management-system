<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_advisor_can_add_a_customer(): void
    {
        $response = $this->actingAs(User::factory()->create())->post('/customers', [
            'name' => 'Amina Yusuf',
            'phone' => '0300 1234567',
        ]);

        $customer = Customer::sole();

        $response->assertRedirect(route('customers.vehicles.create', $customer));
        $this->assertSame('Amina Yusuf', $customer->name);
    }

    public function test_technicians_cannot_open_customer_records(): void
    {
        $technician = User::factory()->technician()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($technician)->get('/customers')->assertForbidden();
        $this->actingAs($technician)->get("/customers/{$customer->id}")->assertForbidden();
        $this->actingAs($technician)->post('/customers', ['name' => 'X', 'phone' => '1'])->assertForbidden();
    }

    public function test_customers_can_be_found_by_registration(): void
    {
        $vehicle = Vehicle::factory()->create(['registration' => 'LEA 4821']);
        Customer::factory()->count(3)->create();

        $this->actingAs(User::factory()->create())
            ->get('/customers?q=lea-4821')
            ->assertOk()
            ->assertViewHas('customers', fn ($customers) => $customers->total() === 1
                && $customers->first()->is($vehicle->customer));
    }

    public function test_a_customer_with_vehicles_cannot_be_deleted(): void
    {
        $vehicle = Vehicle::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete("/customers/{$vehicle->customer_id}")
            ->assertSessionHasErrors('customer');

        $this->assertModelExists($vehicle->customer);
    }

    public function test_a_customer_with_no_history_can_be_deleted(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete("/customers/{$customer->id}")
            ->assertRedirect(route('customers.index'));

        $this->assertModelMissing($customer);
    }
}
