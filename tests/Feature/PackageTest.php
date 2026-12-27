<?php

namespace Tests\Feature;

use App\Enums\ItemKind;
use App\Models\JobCard;
use App\Models\Package;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackageTest extends TestCase
{
    use RefreshDatabase;

    public function test_technicians_cannot_manage_packages(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs($technician)->get('/packages')->assertForbidden();
        $this->actingAs($technician)->post('/packages', [])->assertForbidden();
    }

    public function test_a_package_is_built_from_services_and_edited(): void
    {
        $advisor = User::factory()->create();
        $oil = Service::factory()->create(['name' => 'Oil change', 'price' => 4000]);
        $brakes = Service::factory()->create(['name' => 'Brake check', 'price' => 2000]);
        $filter = Service::factory()->create(['name' => 'Air filter', 'price' => 1000]);

        $this->actingAs($advisor)->get('/packages/create')->assertOk()->assertSee('Oil change');

        $this->actingAs($advisor)
            ->post('/packages', ['name' => 'Full service', 'price' => '50.00', 'services' => [$oil->id], 'is_active' => '1'])
            ->assertSessionHasErrors('services');

        $this->actingAs($advisor)
            ->post('/packages', ['name' => 'Full service', 'price' => '50.00', 'services' => [$oil->id, $brakes->id], 'is_active' => '1'])
            ->assertRedirect('/packages');

        $package = Package::with('services')->sole();

        $this->assertSame(5000, $package->price);
        $this->assertSame(6000, $package->usualPrice());
        $this->assertSame(1000, $package->discount());

        $this->actingAs($advisor)->get('/packages')->assertOk()->assertSee('Full service')->assertSee('saves');
        $this->actingAs($advisor)->get("/packages/{$package->id}/edit")->assertOk();

        $this->actingAs($advisor)
            ->put("/packages/{$package->id}", ['name' => 'Full service', 'price' => '55', 'services' => [$oil->id, $brakes->id, $filter->id]])
            ->assertSessionHasNoErrors();

        $package->refresh();

        $this->assertSame(3, $package->services()->count());
        $this->assertFalse($package->is_active);
    }

    public function test_adding_a_package_shares_its_price_across_the_labour_lines(): void
    {
        $part = Part::factory()->stocked(5)->create(['name' => 'Oil filter', 'sell_price' => 1500]);
        $oil = Service::factory()->create(['name' => 'Oil change', 'price' => 4000, 'hours' => 1]);
        $oil->parts()->attach($part, ['quantity' => 1]);
        $brakes = Service::factory()->create(['name' => 'Brake check', 'price' => 2000, 'hours' => 0.5]);
        $tyres = Service::factory()->create(['name' => 'Tyre rotation', 'price' => 1000]);

        $package = Package::create(['name' => 'Full service', 'price' => 5000]);
        $package->services()->sync([$oil->id, $brakes->id, $tyres->id]);

        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/packages", ['package_id' => $package->id])
            ->assertRedirect()
            ->assertSessionHas('status', 'Full service added to the estimate.');

        $labour = $jobCard->items()->where('kind', ItemKind::Labour)->get()->keyBy('description');
        $parts = $jobCard->items()->where('kind', ItemKind::Part)->get();

        // 5000 shared 4:2:1, the last line taking the rounding.
        $this->assertSame(1429, $labour['Brake check (Full service)']->unit_price);
        $this->assertSame(2857, $labour['Oil change (Full service)']->unit_price);
        $this->assertSame(714, $labour['Tyre rotation (Full service)']->unit_price);
        $this->assertSame(5000, (int) $labour->sum('unit_price'));
        $this->assertSame(1.0, $labour['Oil change (Full service)']->hours);

        $this->assertSame(1500, $parts->sole()->unit_price);
        $this->assertSame($part->id, $parts->sole()->part_id);
    }

    public function test_a_package_that_is_no_longer_offered_cannot_be_added(): void
    {
        $package = Package::create(['name' => 'Old deal', 'price' => 5000, 'is_active' => false]);
        $jobCard = JobCard::factory()->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/packages", ['package_id' => $package->id])
            ->assertSessionHasErrors('package_id');

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertDontSee('Add a package');

        $package->update(['is_active' => true]);

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Add a package');
    }
}
