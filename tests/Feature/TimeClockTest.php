<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeClockTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_technician_clocks_on_and_off_a_job(): void
    {
        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->assignedTo($technician)->create();

        $this->actingAs($technician)
            ->post("/job-cards/{$jobCard->number}/time-entries")
            ->assertRedirect();

        $entry = TimeEntry::sole();
        $this->assertTrue($entry->isRunning());
        $this->assertTrue($entry->user->is($technician));

        $this->travel(95)->minutes();

        $this->actingAs($technician)->patch("/time-entries/{$entry->id}")->assertRedirect();

        $entry->refresh();

        $this->assertFalse($entry->isRunning());
        $this->assertSame(95, $entry->minutes);
        $this->assertSame('1 h 35 min', TimeEntry::format($entry->worked()));
    }

    public function test_starting_on_another_job_stops_the_first_clock(): void
    {
        $technician = User::factory()->technician()->create();
        $first = JobCard::factory()->assignedTo($technician)->create();
        $second = JobCard::factory()->assignedTo($technician)->create();

        $this->actingAs($technician)->post("/job-cards/{$first->number}/time-entries");
        $this->travel(30)->minutes();
        $this->actingAs($technician)->post("/job-cards/{$second->number}/time-entries");

        $this->assertSame(30, $first->timeEntries()->sole()->minutes);
        $this->assertTrue($second->timeEntries()->sole()->isRunning());
        $this->assertSame(1, TimeEntry::running()->count());
    }

    public function test_a_technician_cannot_clock_on_to_someone_elses_job_or_a_closed_one(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs($technician)
            ->post('/job-cards/'.JobCard::factory()->create()->number.'/time-entries')
            ->assertForbidden();

        $closed = JobCard::factory()->assignedTo($technician)->status(JobStatus::Delivered)->create();

        $this->actingAs($technician)
            ->post("/job-cards/{$closed->number}/time-entries")
            ->assertStatus(409);

        $this->assertSame(0, TimeEntry::count());
    }

    public function test_the_front_desk_can_stop_or_remove_anyones_clock_but_technicians_cannot(): void
    {
        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->assignedTo($technician)->create();
        $entry = $jobCard->clockOn($technician);

        $other = User::factory()->technician()->create();

        $this->actingAs($other)->patch("/time-entries/{$entry->id}")->assertForbidden();
        $this->actingAs($other)->delete("/time-entries/{$entry->id}")->assertForbidden();
        $this->actingAs($technician)->delete("/time-entries/{$entry->id}")->assertForbidden();

        $advisor = User::factory()->create();

        $this->actingAs($advisor)->patch("/time-entries/{$entry->id}")->assertRedirect();
        $this->assertFalse($entry->refresh()->isRunning());

        $this->actingAs($advisor)->delete("/time-entries/{$entry->id}")->assertRedirect();
        $this->assertSame(0, TimeEntry::count());
    }

    public function test_the_job_card_shows_time_worked_against_hours_sold(): void
    {
        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->assignedTo($technician)->create();
        JobCardItem::factory()->labour()->for($jobCard)->create(['hours' => 2]);

        $jobCard->clockOn($technician);
        $this->travel(90)->minutes();
        $jobCard->clockOff($technician);

        $this->actingAs($technician)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('1 h 30 min')
            ->assertSee('2 h')
            ->assertSee('Start my clock');
    }

    public function test_the_report_compares_hours_worked_with_hours_billed(): void
    {
        // Started in the morning, so the 90 minutes never run past midnight.
        $this->travelTo(today()->setTime(9, 0));

        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->assignedTo($technician)->create();
        JobCardItem::factory()->labour()->approved()->for($jobCard)->create(['quantity' => 1, 'hours' => 2, 'unit_price' => 9000]);

        $jobCard->clockOn($technician);
        $this->travel(90)->minutes();
        $jobCard->clockOff($technician);

        Invoice::issueFor($jobCard);

        $this->actingAs(User::factory()->owner()->create())
            ->get('/reports?period=today')
            ->assertOk()
            ->assertSee('133% of time worked')
            ->assertViewHas('technicians', fn ($rows) => $rows->count() === 1
                && $rows[0]['worked'] === 90
                && $rows[0]['billed'] === 2.0
                && $rows[0]['labour'] === 9000);
    }
}
