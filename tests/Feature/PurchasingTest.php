<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Mail\PurchaseOrderSent;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_order_is_saved_as_a_draft_and_changes_no_stock(): void
    {
        $supplier = Supplier::factory()->create();
        $part = Part::factory()->stocked(2)->create();

        $this->actingAs($advisor = User::factory()->create())
            ->post('/purchase-orders', [
                'supplier_id' => $supplier->id,
                'expected_on' => today()->addDays(3)->toDateString(),
                'lines' => [
                    ['part_id' => $part->id, 'quantity' => '10', 'unit_cost' => '6.80'],
                    ['part_id' => '', 'quantity' => '', 'unit_cost' => ''],
                ],
            ])
            ->assertSessionHasNoErrors();

        $order = PurchaseOrder::sole();

        $this->assertSame(sprintf('PO-%05d', $order->id), $order->number);
        $this->assertSame(PurchaseOrder::DRAFT, $order->status);
        $this->assertSame(6800, $order->total);
        $this->assertTrue($order->createdBy->is($advisor));
        $this->assertSame(2.0, $part->refresh()->on_hand);
    }

    public function test_an_order_needs_a_supplier_and_at_least_one_part(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/purchase-orders', ['lines' => [['part_id' => '']]])
            ->assertSessionHasErrors(['supplier_id', 'lines']);

        $this->assertSame(0, PurchaseOrder::count());
    }

    public function test_choosing_a_supplier_suggests_their_low_stock_parts(): void
    {
        $supplier = Supplier::factory()->create();
        $low = Part::factory()->stocked(1, 5)->create(['supplier_id' => $supplier->id]);
        Part::factory()->stocked(9, 5)->create(['supplier_id' => $supplier->id]);
        Part::factory()->stocked(0, 5)->create();

        $this->actingAs(User::factory()->create())
            ->get("/purchase-orders/create?supplier={$supplier->id}")
            ->assertOk()
            ->assertViewHas('suggested', fn (array $lines) => count($lines) === 1
                && $lines[0]['part_id'] === $low->id
                && (float) $lines[0]['quantity'] === 9.0);
    }

    public function test_an_order_can_be_emailed_to_the_supplier(): void
    {
        Mail::fake();

        $order = $this->order(Supplier::factory()->create(['email' => 'sales@parts.example']));

        $this->actingAs(User::factory()->create())
            ->post("/purchase-orders/{$order->number}/send", ['email' => '1'])
            ->assertSessionHasNoErrors();

        Mail::assertSent(PurchaseOrderSent::class, fn (PurchaseOrderSent $mail) => $mail->hasTo('sales@parts.example')
            && count($mail->attachments()) === 1);

        $this->assertSame(PurchaseOrder::SENT, $order->refresh()->status);
        $this->assertNotNull($order->sent_at);
    }

    public function test_an_order_phoned_through_is_just_marked_as_sent(): void
    {
        Mail::fake();

        $order = $this->order(Supplier::factory()->create(['email' => null]));
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->post("/purchase-orders/{$order->number}/send", ['email' => '1'])->assertSessionHasErrors('order');
        $this->assertSame(PurchaseOrder::DRAFT, $order->refresh()->status);

        $this->actingAs($advisor)->post("/purchase-orders/{$order->number}/send")->assertSessionHasNoErrors();
        $this->assertSame(PurchaseOrder::SENT, $order->refresh()->status);

        Mail::assertNothingSent();
    }

    public function test_recording_the_delivery_against_an_order_receives_it(): void
    {
        $order = $this->order();
        $part = $order->items()->sole()->part;
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->get("/purchases/create?order={$order->number}")
            ->assertOk()
            ->assertSee('Receiving order')
            ->assertViewHas('ordered', fn (array $lines) => (float) $lines[0]['quantity'] === 10.0);

        $this->actingAs($advisor)
            ->post('/purchases', [
                'purchase_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'reference' => 'SI-5521',
                'received_on' => today()->toDateString(),
                'lines' => [['part_id' => $part->id, 'quantity' => '8', 'unit_cost' => '7.00']],
            ])
            ->assertSessionHasNoErrors();

        $delivery = Purchase::sole();

        $this->assertTrue($delivery->purchaseOrder->is($order));
        $this->assertSame(PurchaseOrder::RECEIVED, $order->refresh()->status);
        $this->assertSame(8.0, $part->refresh()->on_hand);
        $this->assertSame(0, PurchaseOrder::open()->count());

        $this->get("/purchase-orders/{$order->number}")->assertOk()->assertSee('Received in the');
    }

    public function test_a_cancelled_or_received_order_cannot_be_received_or_sent_again(): void
    {
        $order = $this->order();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->post("/purchase-orders/{$order->number}/cancel")->assertRedirect();
        $this->assertSame(PurchaseOrder::CANCELLED, $order->refresh()->status);

        $this->actingAs($advisor)->post("/purchase-orders/{$order->number}/send")->assertStatus(409);
        $this->actingAs($advisor)->get("/purchases/create?order={$order->number}")->assertOk()->assertDontSee('Receiving order');
    }

    public function test_a_late_order_is_flagged(): void
    {
        $order = $this->order();
        $order->forceFill(['expected_on' => today()->addDay()])->save();
        $order->markSent();

        $this->assertFalse($order->isLate());

        $this->travel(3)->days();

        $this->assertTrue($order->fresh()->isLate());

        $this->actingAs(User::factory()->create())->get('/purchase-orders')->assertOk()->assertSee('Late, due');
    }

    public function test_a_delivery_is_a_bill_until_it_is_paid(): void
    {
        $part = Part::factory()->create();
        $supplier = Supplier::factory()->create();
        $delivery = Purchase::receive(
            ['supplier_id' => $supplier->id, 'received_on' => today()->toDateString()],
            [['part_id' => $part->id, 'quantity' => 4.0, 'unit_cost' => 2500]],
        );

        $this->assertFalse($delivery->isPaid());
        $this->assertSame(10000, (int) Purchase::unpaid()->sum('total'));

        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->get('/purchases?unpaid=1')
            ->assertOk()
            ->assertSee('To pay')
            ->assertViewHas('owed', 10000);

        $this->actingAs($advisor)
            ->patch("/purchases/{$delivery->id}/pay", ['paid_on' => today()->toDateString(), 'paid_by' => 'bank_transfer'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($delivery->refresh()->isPaid());
        $this->assertSame(0, Purchase::unpaid()->count());

        $this->get("/purchases/{$delivery->id}")->assertOk()->assertSee('Bill paid');
    }

    public function test_order_pages_and_pdf_render_and_technicians_are_kept_out(): void
    {
        $order = $this->order();

        $this->actingAs(User::factory()->technician()->create())->get('/purchase-orders')->assertForbidden();

        $this->actingAs(User::factory()->create());

        $this->get('/purchase-orders')->assertOk()->assertSee($order->number);
        $this->get('/purchase-orders?all=1')->assertOk();
        $this->get('/purchase-orders/create')->assertOk();
        $this->get("/purchase-orders/{$order->number}")->assertOk()->assertSee('Record the delivery');
        $this->get("/purchase-orders/{$order->number}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/suppliers/{$order->supplier_id}")->assertOk()->assertSee('Order parts');
    }

    private function order(?Supplier $supplier = null): PurchaseOrder
    {
        $supplier ??= Supplier::factory()->create();
        $part = Part::factory()->create(['supplier_id' => $supplier->id]);

        return PurchaseOrder::raise(
            ['supplier_id' => $supplier->id],
            [['part_id' => $part->id, 'quantity' => 10.0, 'unit_cost' => 680]],
        );
    }

    public function test_parts_sent_back_leave_the_shelf_and_come_off_the_bill(): void
    {
        $advisor = User::factory()->create();
        $part = Part::factory()->create();
        $other = Part::factory()->create();

        $purchase = Purchase::receive(
            ['supplier_id' => Supplier::factory()->create()->id, 'received_on' => today()->toDateString()],
            [
                ['part_id' => $part->id, 'quantity' => 10.0, 'unit_cost' => 500],
                ['part_id' => $other->id, 'quantity' => 2.0, 'unit_cost' => 1000],
            ],
            $advisor,
        );
        $item = $purchase->items()->firstWhere('part_id', $part->id);

        $this->actingAs($advisor)->get("/purchases/{$purchase->id}")->assertOk()->assertSee('Send parts back to the supplier');

        $this->actingAs($advisor)
            ->post("/purchases/{$purchase->id}/returns", ['returns' => [$item->id => '4'], 'reason' => 'Wrong size'])
            ->assertSessionHasNoErrors();

        $this->assertSame(6.0, $part->refresh()->on_hand);
        $this->assertSame(4.0, $item->refresh()->returned);
        $this->assertSame(2000, $purchase->refresh()->credited);
        $this->assertSame(5000, $purchase->amountOwed());
        $this->assertSame(5000, Purchase::owed());
        $this->assertSame(MovementType::SupplierReturn, $part->movements()->first()->type);

        $this->actingAs($advisor)
            ->get("/purchases/{$purchase->id}")
            ->assertOk()
            ->assertSee('Wrong size')
            ->assertSee('less $20.00 for parts sent back');

        // No more than was delivered, and no more than is on the shelf.
        $this->actingAs($advisor)
            ->post("/purchases/{$purchase->id}/returns", ['returns' => [$item->id => '7'], 'reason' => 'x'])
            ->assertSessionHasErrors('returns');

        $part->move(-5, MovementType::Issue);

        $this->actingAs($advisor)
            ->post("/purchases/{$purchase->id}/returns", ['returns' => [$item->id => '3'], 'reason' => 'x'])
            ->assertSessionHasErrors('returns');

        $this->actingAs($advisor)
            ->post("/purchases/{$purchase->id}/returns", ['returns' => [$item->id => ''], 'reason' => 'x'])
            ->assertSessionHasErrors('returns');

        $this->assertSame(2000, $purchase->refresh()->credited);
    }

    public function test_a_return_after_the_bill_is_paid_leaves_the_supplier_owing_a_credit(): void
    {
        $advisor = User::factory()->create();
        $part = Part::factory()->create();

        $purchase = Purchase::receive(
            ['received_on' => today()->toDateString()],
            [['part_id' => $part->id, 'quantity' => 3.0, 'unit_cost' => 1500]],
            $advisor,
        );
        $purchase->pay(['amount' => $purchase->amountOwed(), 'method' => 'cash', 'paid_on' => today()->toDateString()]);

        $this->actingAs($advisor)
            ->post("/purchases/{$purchase->id}/returns", ['returns' => [$purchase->items()->sole()->id => '1'], 'reason' => 'Faulty'])
            ->assertSessionHas('status', 'Parts sent back. The supplier owes a credit of $15.00.');

        $this->assertSame(1500, $purchase->refresh()->creditDue());
        $this->assertSame(0, Purchase::owed());

        $this->actingAs($advisor)->get("/purchases/{$purchase->id}")->assertOk()->assertSee('The supplier owes a credit of $15.00');
    }

    public function test_a_delivery_sent_back_in_full_has_nothing_to_pay(): void
    {
        $part = Part::factory()->create();
        $purchase = Purchase::receive(['received_on' => today()->toDateString()], [['part_id' => $part->id, 'quantity' => 2.0, 'unit_cost' => 700]]);

        $purchase->sendBack([$purchase->items()->sole()->id => 2.0], 'Not needed');

        $this->assertTrue($purchase->refresh()->isPaid());
        $this->assertSame(0, Purchase::unpaid()->count());
        $this->assertSame(0.0, $part->refresh()->on_hand);
    }
}
