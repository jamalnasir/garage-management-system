<?php

namespace Tests\Feature;

use App\Enums\FuelType;
use App\Enums\VehicleType;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\VehicleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VehicleCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_starter_list_loads_once_and_can_be_run_again(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get('/vehicle-list')->assertOk()->assertSee('The list is empty');

        $this->actingAs($advisor)->post('/vehicle-list/starter-list')->assertRedirect(route('catalogue.index'));

        $models = VehicleModel::count();

        $this->assertGreaterThan(500, $models);
        $this->assertSame(VehicleType::Pickup, VehicleMake::named('toyota')->models()->firstWhere('name', 'Hilux')->vehicle_type);

        $this->assertSame(0, VehicleCatalogue::loadStarterList());
        $this->assertSame($models, VehicleModel::count());

        $this->actingAs($advisor)->get('/vehicle-list?q=hilux')->assertOk()->assertSee('Toyota Hilux');
    }

    public function test_the_import_command_loads_the_starter_list(): void
    {
        $this->artisan('garage:import-vehicles')->assertSuccessful();

        $this->assertNotNull(VehicleMake::named('Suzuki'));
    }

    public function test_makes_are_matched_whatever_their_case(): void
    {
        VehicleCatalogue::learn('Toyota', 'Corolla', VehicleType::Car);
        VehicleCatalogue::learn('TOYOTA', 'corolla');
        VehicleCatalogue::learn('toyota', 'Hilux', VehicleType::Pickup);

        $this->assertSame(1, VehicleMake::count());
        $this->assertSame(['Corolla', 'Hilux'], VehicleMake::sole()->models->pluck('name')->all());
    }

    public function test_a_new_make_and_model_typed_on_a_vehicle_are_learned(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/customers/{$customer->id}/vehicles", [
                'registration' => 'ABC1234',
                'make' => 'Lada',
                'model' => 'Niva',
                'version' => '1.7i',
                'vehicle_type' => 'suv',
                'fuel_type' => 'petrol',
                'transmission' => 'manual',
            ])
            ->assertSessionHasNoErrors();

        $vehicle = Vehicle::sole();

        $this->assertSame(VehicleType::Suv, $vehicle->vehicle_type);
        $this->assertSame(FuelType::Petrol, $vehicle->fuel_type);
        $this->assertSame('1.7i, petrol, manual', $vehicle->specification());

        $model = VehicleMake::named('Lada')->models()->sole();

        $this->assertSame('Niva', $model->name);
        $this->assertSame(VehicleType::Suv, $model->vehicle_type);

        $this->get("/vehicles/{$vehicle->id}")->assertOk()->assertSee('1.7i, petrol, manual');
        $this->get("/vehicles/{$vehicle->id}/edit")->assertOk();
    }

    public function test_the_form_is_given_a_makes_models_and_their_versions(): void
    {
        $corolla = VehicleCatalogue::learn('Toyota', 'Corolla', VehicleType::Car);
        $corolla->versions()->create(['name' => '1.8 Hybrid', 'fuel_type' => 'hybrid']);
        VehicleCatalogue::learn('Honda', 'Civic', VehicleType::Car);

        $this->actingAs(User::factory()->create())
            ->getJson('/vehicle-list/models?make=toyota')
            ->assertOk()
            ->assertExactJson([
                ['name' => 'Corolla', 'type' => 'car', 'versions' => [['name' => '1.8 Hybrid', 'fuel' => 'hybrid']]],
            ]);

        $this->getJson('/vehicle-list/models?make=Unknown')->assertOk()->assertExactJson([]);
    }

    public function test_the_list_can_be_edited_by_hand(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->post('/vehicle-list/makes', ['name' => 'Lada'])->assertRedirect();
        $make = VehicleMake::sole();

        $this->post("/vehicle-list/makes/{$make->id}/models", ['name' => 'Niva', 'vehicle_type' => 'suv'])->assertSessionHasNoErrors();
        $model = $make->models()->sole();

        $this->put("/vehicle-list/models/{$model->id}", ['name' => 'Niva Legend', 'vehicle_type' => 'suv'])->assertSessionHasNoErrors();
        $this->assertSame('Niva Legend', $model->refresh()->name);

        $this->post("/vehicle-list/models/{$model->id}/versions", ['name' => '1.7i 83 hp', 'year_from' => 2010, 'fuel_type' => 'petrol'])->assertSessionHasNoErrors();
        $version = $model->versions()->sole();
        $this->assertSame('from 2010', $version->years());

        $this->post("/vehicle-list/models/{$model->id}/versions", ['name' => '1.7i 83 hp'])->assertSessionHasErrorsIn("version{$model->id}", 'name');

        $this->get("/vehicle-list/makes/{$make->id}")->assertOk()->assertSee('Niva Legend')->assertSee('1.7i 83 hp');

        $this->delete("/vehicle-list/versions/{$version->id}")->assertRedirect();
        $this->delete("/vehicle-list/models/{$model->id}")->assertRedirect();
        $this->delete("/vehicle-list/makes/{$make->id}")->assertRedirect(route('catalogue.index'));

        $this->assertSame(0, VehicleMake::count());
    }

    public function test_removing_a_make_from_the_list_leaves_vehicles_on_record_alone(): void
    {
        $vehicle = Vehicle::factory()->create(['make' => 'Toyota', 'model' => 'Corolla']);
        $make = VehicleCatalogue::learn('Toyota', 'Corolla')->make;

        $this->actingAs(User::factory()->create())->delete("/vehicle-list/makes/{$make->id}");

        $this->assertSame('Toyota', $vehicle->refresh()->make);
    }

    public function test_a_vin_lookup_returns_what_the_database_knows(): void
    {
        Http::fake(['vpic.nhtsa.dot.gov/*' => Http::response(['Results' => [[
            'Make' => 'TOYOTA',
            'Model' => 'RAV4',
            'ModelYear' => '2019',
            'BodyClass' => 'Sport Utility Vehicle (SUV)/Multi-Purpose Vehicle (MPV)',
            'VehicleType' => 'MULTIPURPOSE PASSENGER VEHICLE (MPV)',
            'FuelTypePrimary' => 'Gasoline',
            'ElectrificationLevel' => 'Strong HEV (Hybrid Electric Vehicle)',
            'DisplacementL' => '2.5',
            'EngineCylinders' => '4',
            'TransmissionStyle' => 'Continuously Variable Transmission (CVT)',
            'Trim' => 'XLE',
        ]]])]);

        $this->actingAs(User::factory()->create())
            ->getJson('/vehicle-list/vin/2t3rwrfv5kw012345')
            ->assertOk()
            ->assertExactJson([
                'make' => 'Toyota',
                'model' => 'RAV4',
                'year' => 2019,
                'version' => '2.5 L, 4 cylinder, XLE',
                'vehicle_type' => 'suv',
                'fuel_type' => 'hybrid',
                'transmission' => 'automatic',
            ]);
    }

    public function test_a_vin_lookup_fails_gently(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->getJson('/vehicle-list/vin/NOT-A-VIN')->assertStatus(422);

        Http::fake(['vpic.nhtsa.dot.gov/*' => Http::response(['Results' => [['Make' => '', 'ErrorCode' => '7']]])]);
        $this->actingAs($advisor)->getJson('/vehicle-list/vin/ZZZ12345678901234')->assertNotFound()->assertJsonStructure(['message']);

        Http::swap(new Factory);
        Http::fake(['vpic.nhtsa.dot.gov/*' => fn () => throw new ConnectionException('timed out')]);
        $this->actingAs($advisor)->getJson('/vehicle-list/vin/ZZZ12345678901234')->assertStatus(503);
    }

    public function test_models_can_be_fetched_from_nhtsa(): void
    {
        Http::fake(['vpic.nhtsa.dot.gov/*' => Http::response(['Results' => [
            ['Make_ID' => 448, 'Make_Name' => 'TOYOTA', 'Model_ID' => 1, 'Model_Name' => 'Tacoma'],
            ['Make_ID' => 448, 'Make_Name' => 'TOYOTA', 'Model_ID' => 2, 'Model_Name' => 'Tundra'],
        ]])]);

        VehicleCatalogue::learn('Toyota', 'Tundra', VehicleType::Pickup);

        $this->assertSame(1, VehicleCatalogue::importFromNhtsa(448, 'truck'));
        $this->assertSame(1, VehicleMake::count());
        $this->assertSame(VehicleType::Pickup, VehicleMake::sole()->models()->firstWhere('name', 'Tacoma')->vehicle_type);
    }

    public function test_shouted_make_names_are_tidied_but_initials_are_kept(): void
    {
        $this->assertSame('Aston Martin', VehicleCatalogue::tidy('ASTON MARTIN'));
        $this->assertSame('Mercedes-Benz', VehicleCatalogue::tidy('MERCEDES-BENZ'));
        $this->assertSame('BMW', VehicleCatalogue::tidy('BMW'));
        $this->assertSame('Land Rover', VehicleCatalogue::tidy('Land Rover'));
    }

    public function test_technicians_cannot_open_the_vehicle_list(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get('/vehicle-list')->assertForbidden();
    }

    public function test_the_vehicle_form_offers_makes_and_the_saved_makes_models_as_dropdowns(): void
    {
        VehicleCatalogue::learn('Toyota', 'Corolla', VehicleType::Car);
        VehicleCatalogue::learn('Toyota', 'Hilux', VehicleType::Pickup);
        VehicleCatalogue::learn('Honda', 'Civic', VehicleType::Car);

        $vehicle = Vehicle::factory()->create(['make' => 'Toyota', 'model' => 'Hilux']);
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->get("/vehicles/{$vehicle->id}/edit")
            ->assertOk()
            ->assertSee('<option value="Toyota" selected>Toyota</option>', false)
            ->assertSee('<option value="Hilux" selected>Hilux</option>', false)
            ->assertSee('<option value="Corolla" >Corolla</option>', false)
            ->assertDontSee('<option value="Civic"', false);

        $this->actingAs($advisor)
            ->get("/customers/{$vehicle->customer_id}/vehicles/create")
            ->assertOk()
            ->assertSee('Choose a make first')
            ->assertSee('Not listed, type it in');
    }

    public function test_a_vehicle_that_is_not_on_the_list_opens_with_its_details_typed_in(): void
    {
        VehicleCatalogue::learn('Toyota', 'Corolla', VehicleType::Car);

        $vehicle = Vehicle::factory()->create(['make' => 'Zastava', 'model' => 'Yugo']);

        $this->actingAs(User::factory()->create())
            ->get("/vehicles/{$vehicle->id}/edit")
            ->assertOk()
            ->assertSee('<option value="__other" selected>', false)
            ->assertSee('value="Zastava"', false)
            ->assertSee('value="Yugo"', false);
    }

    public function test_not_listed_takes_the_name_typed_beside_the_dropdown(): void
    {
        VehicleCatalogue::learn('Toyota', 'Corolla', VehicleType::Car);
        $customer = Customer::factory()->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post("/customers/{$customer->id}/vehicles", [
                'registration' => 'AAA1111',
                'make' => 'Toyota',
                'model' => '__other',
                'model_other' => 'Starlet Glanza',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($advisor)
            ->post("/customers/{$customer->id}/vehicles", [
                'registration' => 'BBB2222',
                'make' => '__other',
                'make_other' => 'Zastava',
                'model' => '__other',
                'model_other' => 'Yugo',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Starlet Glanza', 'Yugo'], Vehicle::orderBy('id')->pluck('model')->all());
        $this->assertSame('Zastava', Vehicle::latest('id')->first()->make);
        $this->assertNotNull(VehicleMake::named('Zastava'));
        $this->assertTrue(VehicleMake::named('Toyota')->models()->where('name', 'Starlet Glanza')->exists());

        $this->actingAs($advisor)
            ->post("/customers/{$customer->id}/vehicles", ['registration' => 'CCC3333', 'make' => '__other', 'make_other' => '  ', 'model' => 'Corolla'])
            ->assertSessionHasErrors('make');
    }
}
