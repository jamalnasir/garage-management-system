<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\JobCardEvent;
use App\Models\JobCardItem;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_checking_in_a_vehicle_opens_a_numbered_job_card(): void
    {
        $advisor = User::factory()->create();
        $technician = User::factory()->technician()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAs($advisor)
            ->post('/job-cards', [
                'vehicle_id' => $vehicle->id,
                'complaint' => 'Brakes squeal when stopping.',
                'odometer' => 84210,
                'technician_id' => $technician->id,
            ])
            ->assertSessionHasNoErrors();

        $jobCard = JobCard::sole();

        $this->assertSame(sprintf('JC-%05d', $jobCard->id), $jobCard->number);
        $this->assertSame(JobStatus::CheckedIn, $jobCard->status);
        $this->assertTrue($jobCard->customer->is($vehicle->customer));
        $this->assertTrue($jobCard->openedBy->is($advisor));
        $this->assertTrue($jobCard->technician->is($technician));
        $this->assertSame(JobCardEvent::OPENED, $jobCard->events()->sole()->type);
    }

    public function test_a_job_cannot_be_assigned_to_someone_who_is_not_a_technician(): void
    {
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->post('/job-cards', [
                'vehicle_id' => Vehicle::factory()->create()->id,
                'complaint' => 'Service.',
                'technician_id' => $advisor->id,
            ])
            ->assertSessionHasErrors('technician_id');
    }

    public function test_technicians_cannot_check_in_vehicles(): void
    {
        $this->actingAs(User::factory()->technician()->create())
            ->post('/job-cards', [
                'vehicle_id' => Vehicle::factory()->create()->id,
                'complaint' => 'Service.',
            ])
            ->assertForbidden();

        $this->assertSame(0, JobCard::count());
    }

    public function test_moving_a_job_is_recorded_in_its_history(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create();

        $this->actingAs($advisor)
            ->patch("/job-cards/{$jobCard->number}/status", ['status' => 'diagnosing'])
            ->assertRedirect(route('job-cards.show', $jobCard));

        $event = $jobCard->events()->sole();

        $this->assertSame(JobStatus::Diagnosing, $jobCard->refresh()->status);
        $this->assertSame(JobStatus::CheckedIn, $event->from_status);
        $this->assertSame(JobStatus::Diagnosing, $event->to_status);
        $this->assertTrue($event->user->is($advisor));
    }

    public function test_the_board_can_move_a_job_with_a_json_request(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patchJson("/job-cards/{$jobCard->number}/status", ['status' => 'in_progress'])
            ->assertOk()
            ->assertExactJson(['status' => 'in_progress']);
    }

    public function test_delivering_a_vehicle_closes_the_job_and_reopening_clears_it(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->status(JobStatus::Ready)->create();

        $jobCard->moveTo(JobStatus::Delivered, $advisor);
        $this->assertNotNull($jobCard->closed_at);
        $this->assertSame(0, JobCard::open()->count());

        $jobCard->moveTo(JobStatus::InProgress, $advisor);
        $this->assertNull($jobCard->closed_at);
        $this->assertSame(1, JobCard::open()->count());
    }

    public function test_a_technician_can_only_move_their_own_jobs(): void
    {
        $technician = User::factory()->technician()->create();
        $mine = JobCard::factory()->assignedTo($technician)->create();
        $someoneElses = JobCard::factory()->create();

        $this->actingAs($technician)
            ->patch("/job-cards/{$mine->number}/status", ['status' => 'in_progress'])
            ->assertRedirect();

        $this->actingAs($technician)
            ->patch("/job-cards/{$someoneElses->number}/status", ['status' => 'in_progress'])
            ->assertForbidden();

        $this->assertSame(JobStatus::InProgress, $mine->refresh()->status);
        $this->assertSame(JobStatus::CheckedIn, $someoneElses->refresh()->status);
    }

    public function test_an_unknown_status_is_rejected(): void
    {
        $jobCard = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patch("/job-cards/{$jobCard->number}/status", ['status' => 'lost'])
            ->assertSessionHasErrors('status');
    }

    public function test_notes_are_added_to_the_history(): void
    {
        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->assignedTo($technician)->create();

        $this->actingAs($technician)
            ->post("/job-cards/{$jobCard->number}/notes", ['body' => 'Front pads worn to 2 mm.'])
            ->assertRedirect(route('job-cards.show', $jobCard));

        $this->assertSame('Front pads worn to 2 mm.', $jobCard->events()->sole()->body);
    }

    public function test_the_board_only_shows_vehicles_still_in_the_workshop(): void
    {
        $open = JobCard::factory()->status(JobStatus::InProgress)->create();
        JobCard::factory()->status(JobStatus::Delivered)->create();

        $this->actingAs(User::factory()->technician()->create())
            ->get('/board')
            ->assertOk()
            ->assertSee($open->number)
            ->assertViewHas('jobCards', fn ($jobCards) => $jobCards->flatten()->count() === 1);
    }

    public function test_my_jobs_filters_the_board_to_the_signed_in_technician(): void
    {
        $technician = User::factory()->technician()->create();
        $mine = JobCard::factory()->assignedTo($technician)->create();
        JobCard::factory()->create();

        $this->actingAs($technician)
            ->get('/board?mine=1')
            ->assertOk()
            ->assertViewHas('jobCards', fn ($jobCards) => $jobCards->flatten()->count() === 1
                && $jobCards->flatten()->first()->is($mine));
    }

    public function test_job_card_pages_render(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->status(JobStatus::AwaitingParts)->create();
        $jobCard->addNote('Ordered the part.', $advisor);

        $this->actingAs($advisor);

        $this->get('/job-cards')->assertOk()->assertSee($jobCard->number);
        $this->get('/job-cards?q='.$jobCard->vehicle->registration)->assertOk()->assertSee($jobCard->number);
        $this->get("/job-cards/{$jobCard->number}")->assertOk()->assertSee('Ordered the part.');
        $this->get("/job-cards/{$jobCard->number}/edit")->assertOk();
        $this->get('/job-cards/create')->assertOk();
        $this->get('/job-cards/create?q='.$jobCard->vehicle->registration)->assertOk()->assertSee($jobCard->customer->name);
        $this->get('/job-cards/create?vehicle='.$jobCard->vehicle_id)->assertOk()->assertSee('already has an open job card');
        $this->get("/vehicles/{$jobCard->vehicle_id}")->assertOk()->assertSee($jobCard->number);
        $this->get("/customers/{$jobCard->customer_id}")->assertOk()->assertSee($jobCard->number);
    }

    public function test_the_workshop_does_not_see_phones_prices_or_deposits_on_a_job_card(): void
    {
        $technician = User::factory()->technician()->create();
        $customer = Customer::factory()->create(['phone' => '+15550001234']);
        $jobCard = JobCard::factory()->assignedTo($technician)->create(['customer_id' => $customer->id]);
        JobCardItem::factory()->create([
            'job_card_id' => $jobCard->id,
            'description' => 'Replace front brake pads',
            'quantity' => 1,
            'unit_price' => 43210,
        ]);
        $jobCard->log('Deposit of $99.00 received.', User::factory()->create());

        $this->actingAs($technician)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('Replace front brake pads')
            ->assertSee($customer->name)
            ->assertDontSee('+15550001234')
            ->assertDontSee('432.10')
            ->assertDontSee('Deposit of');

        $this->actingAs(User::factory()->create())
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('+15550001234')
            ->assertSee('432.10')
            ->assertSee('Deposit of');
    }
}
