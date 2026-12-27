<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Appointment;
use App\Models\Bay;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Capacity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PlannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday, so nothing here lands on the closed Sunday.
        $this->travelTo('2027-03-10 09:00');
    }

    public function test_only_the_front_desk_can_open_the_planner_and_bays(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs($technician)->get('/planner')->assertForbidden();
        $this->actingAs($technician)->get('/bays')->assertForbidden();
        $this->actingAs($technician)->post('/bays', ['name' => 'Lift 9'])->assertForbidden();

        $this->actingAs(User::factory()->create())->get('/planner')->assertOk();
        $this->actingAs(User::factory()->create())->get('/bays')->assertOk();
    }

    public function test_a_bay_can_be_added_renamed_and_taken_out_of_use(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->post('/bays', ['name' => 'Lift 1', 'notes' => 'Two-post'])->assertRedirect('/bays');
        $this->actingAs($advisor)->post('/bays', ['name' => 'Lift 1'])->assertSessionHasErrors('name');

        $bay = Bay::sole();

        $this->actingAs($advisor)->put("/bays/{$bay->id}", ['name' => 'Lift A'])->assertRedirect('/bays');

        $this->assertSame('Lift A', $bay->refresh()->name);
        $this->assertFalse($bay->is_active);

        $this->actingAs($advisor)->get('/bays')->assertOk()->assertSee('Not in use');
    }

    public function test_a_job_is_planned_into_a_bay_from_the_planner(): void
    {
        $bay = Bay::create(['name' => 'Lift 1']);
        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->from('/planner')
            ->patch("/job-cards/{$jobCard->number}/plan", [
                'bay_id' => $bay->id,
                'technician_id' => $technician->id,
                'planned_start' => '2027-03-10T10:00',
                'planned_hours' => '2.5',
            ])
            ->assertRedirect('/planner')
            ->assertSessionHasNoErrors();

        $jobCard->refresh();

        $this->assertSame($bay->id, $jobCard->bay_id);
        $this->assertSame($technician->id, $jobCard->technician_id);
        $this->assertSame('2027-03-10 12:30', $jobCard->plannedEnd()->format('Y-m-d H:i'));
    }

    public function test_two_jobs_cannot_overlap_in_one_bay(): void
    {
        $bay = Bay::create(['name' => 'Lift 1']);
        $other = Bay::create(['name' => 'Lift 2']);
        $first = JobCard::factory()->create(['bay_id' => $bay->id, 'planned_start' => '2027-03-10 10:00', 'planned_hours' => 2]);
        $second = JobCard::factory()->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->patch("/job-cards/{$second->number}/plan", ['bay_id' => $bay->id, 'planned_start' => '2027-03-10T11:00', 'planned_hours' => '1'])
            ->assertSessionHasErrors(['bay_id' => "Lift 1 is taken by {$first->number} ({$first->vehicle->registration}) from Wed 10 Mar, 10:00 to 12:00."]);

        $this->assertNull($second->refresh()->bay_id);

        // Straight after the first job, or in another bay, is fine.
        $this->actingAs($advisor)
            ->patch("/job-cards/{$second->number}/plan", ['bay_id' => $bay->id, 'planned_start' => '2027-03-10T12:00', 'planned_hours' => '1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($advisor)
            ->patch("/job-cards/{$second->number}/plan", ['bay_id' => $other->id, 'planned_start' => '2027-03-10T11:00', 'planned_hours' => '1'])
            ->assertSessionHasNoErrors();

        // A job can be saved again without clashing with itself.
        $this->actingAs($advisor)
            ->patch("/job-cards/{$first->number}/plan", ['bay_id' => $bay->id, 'planned_start' => '2027-03-10T10:00', 'planned_hours' => '3'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_vehicle_that_is_ready_no_longer_holds_its_bay(): void
    {
        $bay = Bay::create(['name' => 'Lift 1']);
        JobCard::factory()->status(JobStatus::Ready)->create(['bay_id' => $bay->id, 'planned_start' => '2027-03-10 10:00', 'planned_hours' => 4]);
        $next = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patch("/job-cards/{$next->number}/plan", ['bay_id' => $bay->id, 'planned_start' => '2027-03-10T11:00', 'planned_hours' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($bay->occupants()->sole()->is($next));
    }

    public function test_an_appointment_holds_a_bay_and_hands_it_to_the_job_at_check_in(): void
    {
        Mail::fake();

        $bay = Bay::create(['name' => 'Lift 1']);
        $advisor = User::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAs($advisor)
            ->post('/appointments', [
                'vehicle_id' => $vehicle->id,
                'scheduled_at' => '2027-03-11T09:00',
                'planned_hours' => '3',
                'bay_id' => $bay->id,
                'reason' => 'Timing belt',
            ])
            ->assertSessionHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertSame(3.0, $appointment->planned_hours);

        // The bay is held, for another appointment and for a job.
        $this->actingAs($advisor)
            ->post('/appointments', [
                'vehicle_id' => Vehicle::factory()->create()->id,
                'scheduled_at' => '2027-03-11T10:00',
                'planned_hours' => '1',
                'bay_id' => $bay->id,
                'reason' => 'Oil change',
            ])
            ->assertSessionHasErrors('bay_id');

        $this->travelTo('2027-03-11 08:55');

        $this->actingAs($advisor)
            ->get("/job-cards/create?vehicle={$vehicle->id}&appointment={$appointment->id}")
            ->assertOk()
            ->assertSee('value="2027-03-11T09:00"', false);

        $this->actingAs($advisor)
            ->post('/job-cards', [
                'vehicle_id' => $vehicle->id,
                'appointment_id' => $appointment->id,
                'complaint' => 'Timing belt',
                'bay_id' => $bay->id,
                'planned_start' => '2027-03-11T09:00',
                'planned_hours' => '3',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($bay->id, JobCard::sole()->bay_id);
    }

    public function test_capacity_is_technicians_times_hours_and_counts_work_starting_that_day(): void
    {
        config(['garage.workday_hours' => 8, 'garage.booking_closed_days' => '7']);

        User::factory()->technician()->count(2)->create();
        User::factory()->technician()->inactive()->create();

        Appointment::factory()->create(['scheduled_at' => '2027-03-10 14:00', 'planned_hours' => 3]);
        Appointment::factory()->create(['scheduled_at' => '2027-03-10 15:00']);
        JobCard::factory()->create(['planned_start' => '2027-03-10 09:00', 'planned_hours' => 5]);
        JobCard::factory()->status(JobStatus::Cancelled)->create(['planned_start' => '2027-03-10 09:00', 'planned_hours' => 6]);
        JobCard::factory()->create(['planned_start' => '2027-03-11 09:00', 'planned_hours' => 20]);

        $days = Capacity::days(CarbonImmutable::parse('2027-03-10'), 5);

        $this->assertSame(16.0, $days['2027-03-10']['available']);
        $this->assertSame(8.0, $days['2027-03-10']['booked']);
        $this->assertSame(50, $days['2027-03-10']['load']);
        $this->assertSame(3, $days['2027-03-10']['vehicles']);
        $this->assertSame(1, $days['2027-03-10']['unsized']);
        $this->assertSame(125, $days['2027-03-11']['load']);

        // Sunday the 14th is closed.
        $this->assertTrue($days['2027-03-14']['closed']);
        $this->assertNull($days['2027-03-14']['load']);
    }

    public function test_the_planner_shows_the_day_by_bay_and_the_jobs_not_yet_planned(): void
    {
        User::factory()->technician()->create();
        $bay = Bay::create(['name' => 'Lift 1']);
        Bay::create(['name' => 'Alignment ramp']);

        $planned = JobCard::factory()->create(['bay_id' => $bay->id, 'planned_start' => '2027-03-10 10:00', 'planned_hours' => 2]);
        $carried = JobCard::factory()->create(['bay_id' => $bay->id, 'planned_start' => '2027-03-08 10:00', 'planned_hours' => 2]);
        $tomorrow = JobCard::factory()->create(['bay_id' => $bay->id, 'planned_start' => '2027-03-11 10:00', 'planned_hours' => 2]);
        $unplanned = JobCard::factory()->create();
        JobCardItem::factory()->labour()->for($unplanned)->create(['hours' => 1.5]);
        $appointment = Appointment::factory()->create(['scheduled_at' => '2027-03-10 15:00', 'reason' => 'Brake fluid change']);

        $response = $this->actingAs(User::factory()->owner()->create())->get('/planner');

        $response->assertOk()
            ->assertSee('10:00 to 12:00')
            ->assertSee('Already here')
            ->assertSee('Free all day.')
            ->assertSee('Brake fluid change')
            ->assertSee('2 of 8 h')
            ->assertSee('value="1.5"', false)
            ->assertViewHas('unplanned', fn ($jobs) => $jobs->sole()->is($unplanned))
            ->assertViewHas('sheet', function ($sheet) use ($planned, $carried, $tomorrow, $appointment) {
                $lift = $sheet[1]['entries']->pluck('job.id');

                return $sheet[0]['bay']->name === 'Alignment ramp'
                    && $lift->contains($planned->id)
                    && $lift->contains($carried->id)
                    && ! $lift->contains($tomorrow->id)
                    && $sheet[2]['bay'] === null
                    && $sheet[2]['entries']->sole()['appointment']->is($appointment);
            });

        $this->actingAs(User::factory()->owner()->create())
            ->get('/planner?date=2027-03-11')
            ->assertOk()
            ->assertViewHas('sheet', fn ($sheet) => $sheet[1]['entries']->sole()['job']->is($tomorrow));

        $this->actingAs(User::factory()->owner()->create())->get('/planner?date=nonsense')->assertOk();
    }

    public function test_the_job_card_and_board_show_the_bay(): void
    {
        $bay = Bay::create(['name' => 'Lift 1']);
        $jobCard = JobCard::factory()->create(['bay_id' => $bay->id, 'planned_start' => '2027-03-10 10:00', 'planned_hours' => 2]);
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Lift 1, from Wed 10 Mar, 10:00');
        $this->actingAs($advisor)->get('/board')->assertOk()->assertSee('Lift 1');
        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}/edit")->assertOk()->assertSee('Workshop plan');
        $this->actingAs($advisor)->get('/appointments')->assertOk();
    }
}
