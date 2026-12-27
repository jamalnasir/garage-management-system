<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_part_with_opening_stock_records_the_first_movement(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/parts', [
                'name' => 'Oil filter',
                'sku' => 'OF-1001',
                'cost_price' => '6.50',
                'sell_price' => '9.50',
                'opening_stock' => '12',
                'reorder_level' => '4',
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $part = Part::sole();

        $this->assertSame(650, $part->cost_price);
        $this->assertSame(950, $part->sell_price);
        $this->assertSame(12.0, $part->on_hand);
        $this->assertSame(MovementType::Adjustment, $part->movements()->sole()->type);
    }

    public function test_recording_a_delivery_raises_stock_and_updates_the_cost_price(): void
    {
        $supplier = Supplier::factory()->create();
        $filter = Part::factory()->stocked(2)->create(['cost_price' => 600]);
        $pads = Part::factory()->create();

        $this->actingAs($advisor = User::factory()->create())
            ->post('/purchases', [
                'supplier_id' => $supplier->id,
                'reference' => 'SI-8841',
                'received_on' => now()->toDateString(),
                'lines' => [
                    ['part_id' => $filter->id, 'quantity' => '10', 'unit_cost' => '6.80'],
                    ['part_id' => '', 'quantity' => '', 'unit_cost' => ''],
                    ['part_id' => $pads->id, 'quantity' => '4', 'unit_cost' => '31.00'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $purchase = Purchase::sole();

        $this->assertSame(2, $purchase->items()->count());
        $this->assertSame(6800 + 12400, $purchase->total);
        $this->assertTrue($purchase->receivedBy->is($advisor));

        $this->assertSame(12.0, $filter->refresh()->on_hand);
        $this->assertSame(680, $filter->cost_price);
        $this->assertSame(4.0, $pads->refresh()->on_hand);

        $movement = $filter->movements()->sole();
        $this->assertSame(MovementType::Purchase, $movement->type);
        $this->assertSame(12.0, $movement->balance);
    }

    public function test_a_delivery_needs_at_least_one_part_and_no_duplicates(): void
    {
        $part = Part::factory()->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/purchases', ['received_on' => now()->toDateString(), 'lines' => [['part_id' => '']]])
            ->assertSessionHasErrors('lines');

        $this->actingAs($advisor)
            ->post('/purchases', [
                'received_on' => now()->toDateString(),
                'lines' => [
                    ['part_id' => $part->id, 'quantity' => 1, 'unit_cost' => 5],
                    ['part_id' => $part->id, 'quantity' => 2, 'unit_cost' => 5],
                ],
            ])
            ->assertSessionHasErrors('lines.0.part_id');

        $this->assertSame(0, Purchase::count());
    }

    public function test_a_stock_count_records_the_difference(): void
    {
        $part = Part::factory()->stocked(10)->create();

        $this->actingAs(User::factory()->create())
            ->post("/parts/{$part->id}/count", ['counted' => '7', 'note' => 'Stock take'])
            ->assertSessionHasNoErrors();

        $this->assertSame(7.0, $part->refresh()->on_hand);
        $this->assertSame(-3.0, $part->movements()->sole()->quantity);
    }

    public function test_the_low_stock_list_only_holds_parts_at_or_below_their_reorder_level(): void
    {
        $low = Part::factory()->stocked(2, 5)->create();
        Part::factory()->stocked(9, 5)->create();
        Part::factory()->stocked(0)->create();
        Part::factory()->stocked(0, 5)->create(['is_active' => false]);

        $this->assertTrue(Part::lowStock()->sole()->is($low));

        $this->actingAs(User::factory()->create())
            ->get('/parts?low=1')
            ->assertOk()
            ->assertViewHas('lowCount', 1)
            ->assertViewHas('parts', fn ($parts) => $parts->total() === 1);
    }

    public function test_a_stock_part_on_an_estimate_can_be_taken_and_returned(): void
    {
        $technician = User::factory()->technician()->create();
        $part = Part::factory()->stocked(5)->create(['cost_price' => 3000, 'sell_price' => 4500]);
        $jobCard = JobCard::factory()->assignedTo($technician)->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/items", [
                'kind' => 'part',
                'part_id' => $part->id,
                'description' => $part->name,
                'quantity' => 2,
                'unit_price' => '45.00',
            ])
            ->assertSessionHasNoErrors();

        $item = $jobCard->items()->sole();
        $this->assertTrue($item->part->is($part));
        $this->assertSame(5.0, $part->refresh()->on_hand);

        $this->actingAs($technician)->post("/items/{$item->id}/issue")->assertRedirect();

        $this->assertSame(3.0, $part->refresh()->on_hand);
        $this->assertSame(3000, $item->refresh()->unit_cost);
        $this->assertTrue($item->isIssued());
        $this->assertTrue($part->movements()->first()->jobCard->is($jobCard));

        $this->actingAs($technician)->post("/items/{$item->id}/issue")->assertRedirect();
        $this->assertSame(3.0, $part->refresh()->on_hand);

        $this->actingAs($technician)->delete("/items/{$item->id}/issue")->assertRedirect();

        $this->assertSame(5.0, $part->refresh()->on_hand);
        $this->assertFalse($item->refresh()->isIssued());
    }

    public function test_a_technician_cannot_take_parts_for_someone_elses_job(): void
    {
        $part = Part::factory()->stocked(5)->create();
        $item = JobCardItem::factory()->part()->create(['part_id' => $part->id]);

        $this->actingAs(User::factory()->technician()->create())
            ->post("/items/{$item->id}/issue")
            ->assertForbidden();

        $this->assertSame(5.0, $part->refresh()->on_hand);
    }

    public function test_labour_lines_cannot_be_linked_to_a_stock_part(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/job-cards/{$jobCard->number}/items", [
                'kind' => 'labour',
                'part_id' => Part::factory()->create()->id,
                'description' => 'Fit part',
                'quantity' => 1,
                'unit_price' => 10,
            ])
            ->assertSessionHasErrors('part_id');
    }

    public function test_declining_or_removing_a_line_puts_its_part_back(): void
    {
        $advisor = User::factory()->create();
        $part = Part::factory()->stocked(5)->create();
        $declined = JobCardItem::factory()->part()->create(['part_id' => $part->id, 'quantity' => 1]);
        $removed = JobCardItem::factory()->part()->create(['part_id' => $part->id, 'quantity' => 2]);

        $declined->issue($advisor);
        $removed->issue($advisor);
        $this->assertSame(2.0, $part->refresh()->on_hand);

        $this->actingAs($advisor)->patch("/items/{$declined->id}/approval", ['approval' => 'declined']);
        $this->assertSame(3.0, $part->refresh()->on_hand);

        $this->actingAs($advisor)->delete("/items/{$removed->id}");
        $this->assertSame(5.0, $part->refresh()->on_hand);
    }

    public function test_changing_the_quantity_of_an_issued_line_puts_the_old_quantity_back(): void
    {
        $advisor = User::factory()->create();
        $part = Part::factory()->stocked(5)->create();
        $item = JobCardItem::factory()->part()->approved()->create(['part_id' => $part->id, 'quantity' => 2]);
        $item->issue($advisor);

        $this->actingAs($advisor)
            ->put("/items/{$item->id}", [
                'kind' => 'part',
                'part_id' => $part->id,
                'description' => $item->description,
                'quantity' => 3,
                'unit_price' => '10.00',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(5.0, $part->refresh()->on_hand);
        $this->assertFalse($item->refresh()->isIssued());
        $this->assertSame(3.0, $item->quantity);
    }

    public function test_invoicing_takes_any_parts_nobody_issued_and_records_their_cost(): void
    {
        $part = Part::factory()->stocked(5)->create(['cost_price' => 3000]);
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->part()->approved()->for($jobCard)->create(['part_id' => $part->id, 'quantity' => 2, 'unit_price' => 4500]);
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['unit_price' => 6000]);
        JobCardItem::factory()->part()->declined()->for($jobCard)->create(['part_id' => $part->id, 'quantity' => 1]);

        $invoice = Invoice::issueFor($jobCard);

        $this->assertSame(3.0, $part->refresh()->on_hand);
        $this->assertSame(6000, $invoice->items()->sum('cost'));
        $this->assertSame(15000, $invoice->total);
    }

    public function test_technicians_cannot_open_the_parts_pages(): void
    {
        $technician = User::factory()->technician()->create();
        $part = Part::factory()->create();

        $this->actingAs($technician)->get('/parts')->assertForbidden();
        $this->actingAs($technician)->get("/parts/{$part->id}")->assertForbidden();
        $this->actingAs($technician)->get('/purchases/create')->assertForbidden();
        $this->actingAs($technician)->get('/suppliers')->assertForbidden();
    }

    public function test_stock_pages_render(): void
    {
        $advisor = User::factory()->create();
        $supplier = Supplier::factory()->create();
        $part = Part::factory()->stocked(1, 3)->create(['supplier_id' => $supplier->id]);
        $purchase = Purchase::receive(
            ['supplier_id' => $supplier->id, 'received_on' => now()->toDateString()],
            [['part_id' => $part->id, 'quantity' => 1.0, 'unit_cost' => 500]],
            $advisor,
        );
        $item = JobCardItem::factory()->part()->create(['part_id' => $part->id]);
        $item->issue($advisor);

        $this->actingAs($advisor);

        $this->get('/parts')->assertOk()->assertSee($part->name);
        $this->get('/parts/create')->assertOk();
        $this->get("/parts/{$part->id}")->assertOk()->assertSee('Used on a job')->assertSee('Received from supplier');
        $this->get("/parts/{$part->id}/edit")->assertOk();
        $this->get('/suppliers')->assertOk()->assertSee($supplier->name);
        $this->get('/suppliers/create')->assertOk();
        $this->get("/suppliers/{$supplier->id}")->assertOk()->assertSee($part->name);
        $this->get("/suppliers/{$supplier->id}/edit")->assertOk();
        $this->get('/purchases')->assertOk();
        $this->get('/purchases/create')->assertOk()->assertSee($part->name);
        $this->get("/purchases/{$purchase->id}")->assertOk()->assertSee($part->name);
        $this->get("/job-cards/{$item->jobCard->number}")->assertOk()->assertSee('Return to stock');
        $this->get("/items/{$item->id}/edit")->assertOk()->assertSee('Already taken from stock');
    }

    public function test_a_part_is_found_by_any_of_its_numbers(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/parts', [
                'name' => 'Oil filter',
                'sku' => 'OF-100',
                'oem_number' => '04152-YZZA1',
                'alternative_numbers' => 'W 712/75, OC 1063',
                'barcode' => '4011558712750',
                'sell_price' => '12',
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $part = Part::sole();
        Part::factory()->create(['name' => 'Air filter']);

        foreach (['04152', 'OC 1063'] as $term) {
            $this->actingAs($advisor)->get('/parts?q='.urlencode($term))->assertOk()->assertSee('Oil filter')->assertDontSee('Air filter');
        }

        // A scan or an exact number opens the part itself.
        foreach (['4011558712750', 'OF-100', sprintf('P%06d', $part->id)] as $code) {
            $this->actingAs($advisor)->get('/parts?q='.$code)->assertRedirect(route('parts.show', $part));
        }

        $this->actingAs($advisor)
            ->post('/parts', ['name' => 'Copy', 'barcode' => '4011558712750', 'sell_price' => '1'])
            ->assertSessionHasErrors('barcode');
    }

    public function test_barcode_labels_can_be_printed_for_one_part_or_a_search(): void
    {
        $advisor = User::factory()->create();
        $withBarcode = Part::factory()->create(['name' => 'Oil filter', 'barcode' => '4011558712750']);
        $withSku = Part::factory()->create(['name' => 'Brake pads', 'sku' => 'BP-7']);
        $bare = Part::factory()->create(['name' => 'Wiper blade', 'sku' => null]);

        $this->assertSame('4011558712750', $withBarcode->labelCode());
        $this->assertSame('BP-7', $withSku->labelCode());
        $this->assertSame(sprintf('P%06d', $bare->id), $bare->labelCode());

        $this->actingAs($advisor)
            ->get("/parts/labels?part={$withSku->id}&copies=4")
            ->assertOk()
            ->assertSee('4 labels')
            ->assertSee('<svg', false)
            ->assertDontSee('Oil filter');

        $this->actingAs($advisor)
            ->get('/parts/labels?q=filter')
            ->assertOk()
            ->assertSee('1 label,')
            ->assertSee('Oil filter');

        $this->actingAs($advisor)->get("/parts/{$bare->id}")->assertOk()->assertSee('Barcode label');
        $this->actingAs(User::factory()->technician()->create())->get('/parts/labels')->assertForbidden();
    }

    public function test_a_stock_count_corrects_only_the_parts_that_were_counted(): void
    {
        $advisor = User::factory()->create();
        $short = Part::factory()->stocked(10)->create(['location' => 'Rack A']);
        $right = Part::factory()->stocked(4)->create(['location' => 'Rack A']);
        $skipped = Part::factory()->stocked(7)->create(['location' => 'Rack B']);

        $this->actingAs($advisor)
            ->get('/stock-count?location='.urlencode('Rack A'))
            ->assertOk()
            ->assertSee($short->name)
            ->assertDontSee($skipped->name);

        $this->actingAs($advisor)
            ->post('/stock-count', ['counted' => [$short->id => '8', $right->id => '4', $skipped->id => '']])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', '2 parts counted: 1 corrected, 1 already right.');

        $this->assertSame(8.0, $short->refresh()->on_hand);
        $this->assertSame(7.0, $skipped->refresh()->on_hand);
        $this->assertSame(0, $right->movements()->count());

        $movement = $short->movements()->sole();

        $this->assertSame(MovementType::Adjustment, $movement->type);
        $this->assertSame(-2.0, $movement->quantity);
        $this->assertSame('Stock count', $movement->note);

        $this->actingAs($advisor)
            ->post('/stock-count', ['counted' => [$short->id => '-1']])
            ->assertSessionHasErrors('counted.'.$short->id);
    }
}
