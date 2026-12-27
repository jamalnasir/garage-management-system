<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Part;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_front_desk_starts_on_a_summary_of_what_is_waiting(): void
    {
        $technician = User::factory()->technician()->create(['name' => 'Tariq Mahmood']);

        JobCard::factory()->status(JobStatus::Ready)->create();
        $late = JobCard::factory()->status(JobStatus::InProgress)->create(['promised_at' => now()->subHour(), 'technician_id' => $technician->id]);
        $late->clockOn($technician);
        JobCard::factory()->status(JobStatus::Delivered)->create();
        Part::factory()->stocked(1, 5)->create();
        $appointment = Appointment::factory()->create(['scheduled_at' => today()->setTime(23, 30)]);

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk()
            ->assertSee('job is past the time it was promised')
            ->assertSee('vehicle is ready and waiting to be collected')
            ->assertSee('part is low on stock')
            ->assertSee('2 vehicles')
            ->assertSee($appointment->vehicle->registration)
            ->assertSee('Tariq Mahmood')
            ->assertSeeInOrder(['Tariq Mahmood', 'On', $late->number, 'since'])
            ->assertDontSee('Invoiced today')
            ->assertViewHas('attention', fn ($attention) => $attention->count() === 3);
    }

    public function test_only_the_owner_sees_money_on_the_summary(): void
    {
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'unit_price' => 12000]);
        Invoice::issueFor($jobCard);

        $this->actingAs(User::factory()->owner()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('Invoiced today')
            ->assertViewHas('money', fn ($money) => $money['today'] === 12000 && $money['month'] === 12000 && $money['owedByCustomers'] === 12000);
    }

    public function test_a_quiet_day_says_so(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('Nothing is waiting on the front desk right now.')
            ->assertSee('No more vehicles are booked in for today.');
    }

    public function test_technicians_go_straight_to_the_board(): void
    {
        $this->actingAs(User::factory()->technician()->create())->get('/')->assertRedirect('/board');
    }
}
