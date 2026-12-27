<?php

namespace Tests\Feature;

use App\Enums\ItemKind;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_service_is_saved_with_its_parts(): void
    {
        $pads = Part::factory()->create();
        $cleaner = Part::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post('/services', [
                'name' => 'Front brake pad replacement',
                'price' => '60.00',
                'hours' => '1.5',
                'is_active' => '1',
                'parts' => [
                    ['part_id' => $pads->id, 'quantity' => '1'],
                    ['part_id' => '', 'quantity' => ''],
                    ['part_id' => $cleaner->id, 'quantity' => '0.5'],
                ],
            ])
            ->assertRedirect(route('services.index'));

        $service = Service::sole();

        $this->assertSame(6000, $service->price);
        $this->assertSame(1.5, $service->hours);
        $this->assertTrue($service->taxable);
        $this->assertEqualsCanonicalizing([$pads->id, $cleaner->id], $service->parts->modelKeys());
        $this->assertSame(0.5, (float) $service->parts->find($cleaner)->pivot->quantity);
    }

    public function test_editing_a_service_replaces_its_parts(): void
    {
        $service = Service::factory()->create();
        $old = Part::factory()->create();
        $new = Part::factory()->create();
        $service->parts()->attach($old, ['quantity' => 1]);

        $this->actingAs(User::factory()->create())
            ->put("/services/{$service->id}", [
                'name' => $service->name,
                'price' => '45',
                'parts' => [['part_id' => $new->id, 'quantity' => 2]],
            ])
            ->assertSessionHasNoErrors();

        $service->refresh();

        $this->assertSame([$new->id], $service->parts->modelKeys());
        $this->assertFalse($service->is_active);
    }

    public function test_adding_a_service_to_an_estimate_adds_labour_and_stock_parts(): void
    {
        $pads = Part::factory()->stocked(4)->create(['sell_price' => 5400]);
        $service = Service::factory()->create(['name' => 'Front brake pad replacement', 'price' => 6000, 'hours' => 1.5]);
        $service->parts()->attach($pads, ['quantity' => 1]);
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/services", ['service_id' => $service->id])
            ->assertSessionHasNoErrors();

        [$labour, $part] = $jobCard->items;

        $this->assertSame(ItemKind::Labour, $labour->kind);
        $this->assertSame('Front brake pad replacement', $labour->description);
        $this->assertSame(6000, $labour->unit_price);
        $this->assertSame(1.5, $labour->hours);

        $this->assertSame(ItemKind::Part, $part->kind);
        $this->assertSame($pads->id, $part->part_id);
        $this->assertSame(5400, $part->unit_price);
        $this->assertSame(4.0, $pads->refresh()->on_hand);

        $this->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('1.5 h');
    }

    public function test_a_service_no_longer_offered_cannot_be_added(): void
    {
        $service = Service::factory()->create(['is_active' => false]);
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/services", ['service_id' => $service->id])
            ->assertSessionHasErrors('service_id');

        $this->assertSame(0, $jobCard->items()->count());
    }

    public function test_labour_hours_are_carried_onto_the_invoice(): void
    {
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 2, 'hours' => 1.5]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['hours' => null]);

        $invoice = Invoice::issueFor($jobCard);

        $this->assertEquals(3.0, $invoice->items()->sum('hours'));
    }

    public function test_hours_cannot_be_set_on_a_part_line(): void
    {
        $item = JobCardItem::factory()->part()->create();

        $this->actingAs(User::factory()->create())
            ->put("/items/{$item->id}", [
                'kind' => 'part',
                'description' => $item->description,
                'quantity' => 1,
                'unit_price' => '10',
                'hours' => '2',
            ])
            ->assertSessionHasErrors('hours');
    }

    public function test_technicians_cannot_open_the_price_list(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get('/services')->assertForbidden();
    }

    public function test_service_pages_render(): void
    {
        $service = Service::factory()->create();
        $service->parts()->attach(Part::factory()->create(), ['quantity' => 2]);

        $this->actingAs(User::factory()->create());

        $this->get('/services')->assertOk()->assertSee($service->name);
        $this->get('/services/create')->assertOk();
        $this->get("/services/{$service->id}/edit")->assertOk();
        $this->get('/job-cards/'.JobCard::factory()->create()->number)->assertOk()->assertSee('Add from the price list');
    }

    public function test_the_starter_list_adds_unpriced_services_that_stay_off_estimates(): void
    {
        $existing = Service::factory()->create(['name' => 'oil change', 'price' => 4500]);
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get('/services')->assertOk()->assertSee('Load the starter list');

        $this->actingAs($advisor)->post('/services/starter-list')->assertRedirect('/services');

        $this->assertSame(4500, $existing->refresh()->price);
        $this->assertSame('General maintenance', $existing->category);
        $this->assertTrue($existing->is_active);
        $this->assertSame(1, Service::where('name', 'like', 'oil change')->count());

        $added = Service::firstWhere('name', 'Brake pad replacement');

        $this->assertSame('Brake system', $added->category);
        $this->assertTrue($added->needsPrice());

        $this->actingAs($advisor)
            ->get('/services')
            ->assertOk()
            ->assertSee('Brake system')
            ->assertSee('Set a price to offer it')
            ->assertDontSee('Load the starter list');

        $jobCard = JobCard::factory()->create();

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/services", ['service_id' => $added->id])
            ->assertSessionHasErrors('service_id');

        $count = Service::count();
        $this->actingAs($advisor)->post('/services/starter-list');
        $this->assertSame($count, Service::count());
    }

    public function test_a_service_has_a_category_and_the_estimate_groups_by_it(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/services', ['name' => 'Wheel alignment', 'category' => 'Tyres and wheels', 'price' => '40', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Tyres and wheels', Service::sole()->category);

        $jobCard = JobCard::factory()->create();

        $this->actingAs($advisor)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('<optgroup label="Tyres and wheels">', false);
    }
}
