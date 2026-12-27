<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_complaint_is_recorded_against_a_customer_and_one_of_their_jobs(): void
    {
        $jobCard = JobCard::factory()->create();
        $customer = $jobCard->customer;
        $advisor = User::factory()->create();

        $this->actingAs($advisor)->get("/customers/{$customer->id}")->assertOk()->assertSee('Record a complaint');

        $this->actingAs($advisor)
            ->post("/customers/{$customer->id}/complaints", [
                'details' => 'Rattle from the dashboard since the service.',
                'received_on' => today()->toDateString(),
                'job_card_id' => $jobCard->id,
            ])
            ->assertSessionHasNoErrors();

        $complaint = Complaint::sole();

        $this->assertTrue($complaint->isOpen());
        $this->assertTrue($complaint->jobCard->is($jobCard));
        $this->assertTrue($complaint->recordedBy->is($advisor));

        $this->actingAs($advisor)->get('/complaints')->assertOk()->assertSee('Rattle from the dashboard')->assertSee('Open (1)');
        $this->actingAs($advisor)->get("/complaints/{$complaint->id}")->assertOk()->assertSee($jobCard->number);
        $this->actingAs($advisor)->get("/customers/{$customer->id}")->assertOk()->assertSee('Rattle from the dashboard');
        $this->actingAs($advisor)->get('/board')->assertOk()->assertSee('1 open');
    }

    public function test_a_complaint_cannot_point_at_another_customers_job(): void
    {
        $customer = Customer::factory()->create();
        $other = JobCard::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post("/customers/{$customer->id}/complaints", [
                'details' => 'Late.',
                'received_on' => today()->toDateString(),
                'job_card_id' => $other->id,
            ])
            ->assertSessionHasErrorsIn('complaint', 'job_card_id');

        $this->assertSame(0, Complaint::count());
    }

    public function test_resolving_a_complaint_records_what_was_done_and_it_can_be_opened_again(): void
    {
        $advisor = User::factory()->create();
        $complaint = new Complaint(['details' => 'Car returned dirty.', 'received_on' => today()->subDays(2)]);
        $complaint->customer()->associate(Customer::factory()->create());
        $complaint->save();

        $this->actingAs($advisor)->patch("/complaints/{$complaint->id}", ['resolution' => ''])->assertSessionHasErrors('resolution');

        $this->actingAs($advisor)
            ->patch("/complaints/{$complaint->id}", ['resolution' => 'Valeted free of charge, customer satisfied.'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($complaint->refresh()->isOpen());
        $this->assertTrue($complaint->resolvedBy->is($advisor));

        $this->actingAs($advisor)->get('/complaints')->assertOk()->assertSee('No open complaints');
        $this->actingAs($advisor)->get('/complaints?all=1')->assertOk()->assertSee('Car returned dirty.');

        $this->actingAs($advisor)->patch("/complaints/{$complaint->id}", ['reopen' => '1']);

        $this->assertTrue($complaint->refresh()->isOpen());
        $this->assertSame('Valeted free of charge, customer satisfied.', $complaint->resolution);
    }

    public function test_technicians_cannot_see_complaints(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get('/complaints')->assertForbidden();
    }
}
