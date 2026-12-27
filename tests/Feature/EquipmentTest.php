<?php

namespace Tests\Feature;

use App\Models\Bay;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_technicians_cannot_manage_equipment(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs($technician)->get('/equipment')->assertForbidden();
        $this->actingAs($technician)->post('/equipment', ['name' => 'Lift'])->assertForbidden();
    }

    public function test_equipment_is_added_and_edited(): void
    {
        $advisor = User::factory()->create();
        $bay = Bay::create(['name' => 'Lift 1']);

        $this->actingAs($advisor)
            ->post('/equipment', [
                'name' => 'Two-post lift',
                'kind' => 'Lift',
                'serial_number' => 'TP-4471',
                'bay_id' => $bay->id,
                'check_interval_months' => '12',
                'next_check_on' => today()->addMonths(2)->toDateString(),
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $equipment = Equipment::sole();

        $this->assertTrue($equipment->is_active);
        $this->assertSame($bay->id, $equipment->bay_id);

        $this->actingAs($advisor)->get('/equipment')->assertOk()->assertSee('Two-post lift')->assertSee('TP-4471');
        $this->actingAs($advisor)->get("/equipment/{$equipment->id}")->assertOk()->assertSee('Every 12 months');
        $this->actingAs($advisor)->get("/equipment/{$equipment->id}/edit")->assertOk();
        $this->actingAs($advisor)->get('/equipment/create')->assertOk();

        // Unticking "In use" retires it.
        $this->actingAs($advisor)
            ->put("/equipment/{$equipment->id}", ['name' => 'Two-post lift'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($equipment->refresh()->is_active);
        $this->actingAs($advisor)->get('/equipment')->assertDontSee('TP-4471');
        $this->actingAs($advisor)->get('/equipment?retired=1')->assertSee('TP-4471');
    }

    public function test_the_type_is_chosen_from_a_list_or_typed_in_when_it_is_not_there(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->get('/equipment/create')
            ->assertOk()
            ->assertSee('<option value="Lift"', false)
            ->assertSee('Not listed, type it in');

        $this->actingAs($advisor)
            ->post('/equipment', ['name' => 'Spray booth', 'kind' => '__other', 'kind_other' => 'Paint booth', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $equipment = Equipment::sole();
        $this->assertSame('Paint booth', $equipment->kind);

        // A type the garage typed in is offered from then on, already chosen.
        $this->actingAs($advisor)
            ->get("/equipment/{$equipment->id}/edit")
            ->assertOk()
            ->assertSee('<option value="Paint booth" selected', false);

        // The typing box is ignored unless "Not listed" is chosen.
        $this->actingAs($advisor)
            ->put("/equipment/{$equipment->id}", ['name' => 'Spray booth', 'kind' => 'Compressor', 'kind_other' => 'Ignored', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Compressor', $equipment->refresh()->kind);
    }

    public function test_recording_a_service_moves_the_next_date_on_by_the_interval(): void
    {
        $advisor = User::factory()->create();
        $equipment = Equipment::create(['name' => 'Compressor', 'check_interval_months' => 6, 'next_check_on' => today()->subDays(3)]);

        $this->assertTrue($equipment->isDue());

        $this->actingAs($advisor)
            ->post("/equipment/{$equipment->id}/checks", [
                'done_on' => today()->toDateString(),
                'details' => 'Oil and filter changed, safety valve tested',
                'done_by' => 'Airline Services',
                'cost' => '85.50',
            ])
            ->assertRedirect("/equipment/{$equipment->id}");

        $equipment->refresh();
        $check = $equipment->checks->sole();

        $this->assertTrue($equipment->next_check_on->isSameDay(today()->addMonthsNoOverflow(6)));
        $this->assertFalse($equipment->isDue());
        $this->assertSame(8550, $check->cost);
        $this->assertTrue($check->recordedBy->is($advisor));

        $this->actingAs($advisor)->get("/equipment/{$equipment->id}")->assertOk()->assertSee('Airline Services');
    }

    public function test_a_next_date_given_with_the_service_wins_over_the_interval(): void
    {
        $equipment = Equipment::create(['name' => 'Torque wrench', 'check_interval_months' => 12]);

        $this->actingAs(User::factory()->create())
            ->post("/equipment/{$equipment->id}/checks", [
                'done_on' => today()->toDateString(),
                'details' => 'Calibrated',
                'next_check_on' => today()->addMonths(3)->toDateString(),
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($equipment->refresh()->next_check_on->isSameDay(today()->addMonths(3)));

        $this->actingAs(User::factory()->create())
            ->post("/equipment/{$equipment->id}/checks", ['done_on' => today()->addDay()->toDateString(), 'details' => 'Calibrated'])
            ->assertSessionHasErrors('done_on');
    }

    public function test_equipment_that_is_due_is_flagged_in_the_menu_and_on_the_today_page(): void
    {
        Equipment::create(['name' => 'Lift A', 'next_check_on' => today()->subDay()]);
        Equipment::create(['name' => 'Lift B', 'next_check_on' => today()->addDays(5)]);
        Equipment::create(['name' => 'Old jack', 'next_check_on' => today()->subYear(), 'is_active' => false]);

        $this->assertSame(1, Equipment::due()->count());
        $this->assertTrue(Equipment::firstWhere('name', 'Lift B')->isDueSoon());

        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('piece of equipment is due a service or calibration')
            ->assertSee('1 due');

        $this->actingAs(User::factory()->create())->get('/equipment')->assertOk()->assertSee('Overdue')->assertSee('in 5 days');
    }
}
