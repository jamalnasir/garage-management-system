<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_registration_is_stored_without_separators(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/customers/{$customer->id}/vehicles", [
                'registration' => ' abc-12 34 ',
                'make' => 'Toyota',
                'model' => 'Corolla',
                'year' => 2019,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('ABC1234', $customer->vehicles()->sole()->registration);
    }

    public function test_the_same_registration_cannot_be_added_twice(): void
    {
        Vehicle::factory()->create(['registration' => 'ABC1234']);
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/customers/{$customer->id}/vehicles", [
                'registration' => 'abc 1234',
                'make' => 'Honda',
                'model' => 'Civic',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(0, $customer->vehicles()->count());
    }

    public function test_a_vehicle_can_keep_its_registration_when_edited(): void
    {
        $vehicle = Vehicle::factory()->create(['registration' => 'ABC1234']);

        $this->actingAs(User::factory()->create())
            ->put("/vehicles/{$vehicle->id}", [
                'registration' => 'ABC 1234',
                'make' => $vehicle->make,
                'model' => $vehicle->model,
                'color' => 'Green',
            ])
            ->assertRedirect(route('vehicles.show', $vehicle));

        $this->assertSame('Green', $vehicle->refresh()->color);
    }
}
