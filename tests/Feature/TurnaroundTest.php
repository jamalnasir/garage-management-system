<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\JobCard;
use App\Models\User;
use App\Support\ReportPeriod;
use App\Support\Turnaround;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TurnaroundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['garage.require_quality_check' => false]);
    }

    public function test_time_is_split_by_stage_from_the_job_history(): void
    {
        $technician = User::factory()->technician()->create();

        $this->travelTo('2027-03-08 08:00');
        $jobCard = JobCard::factory()->assignedTo($technician)->create(['promised_at' => '2027-03-08 17:00']);

        $this->travelTo('2027-03-08 09:00');
        $jobCard->moveTo(JobStatus::Diagnosing);
        $this->travelTo('2027-03-08 10:00');
        $jobCard->moveTo(JobStatus::InProgress);
        $this->travelTo('2027-03-08 12:00');
        $jobCard->moveTo(JobStatus::AwaitingParts);
        $this->travelTo('2027-03-08 16:00');
        $jobCard->moveTo(JobStatus::InProgress);
        $this->travelTo('2027-03-08 18:00');
        $jobCard->moveTo(JobStatus::Ready);
        $this->travelTo('2027-03-09 08:00');
        $jobCard->moveTo(JobStatus::Delivered);

        // Still open, so not counted.
        JobCard::factory()->create();

        $turnaround = Turnaround::for(ReportPeriod::preset('month'));

        $this->assertSame(1, $turnaround['jobs']);
        $this->assertSame(10.0, $turnaround['toReady']);
        $this->assertSame(14.0, $turnaround['collection']);
        $this->assertSame(24.0, $turnaround['total']);
        $this->assertSame(1, $turnaround['promised']);
        $this->assertSame(0, $turnaround['onTime']);

        $stages = $turnaround['stages']->mapWithKeys(fn (array $stage) => [$stage['status']->value => $stage['hours']]);

        $this->assertSame(1.0, $stages['checked_in']);
        $this->assertSame(1.0, $stages['diagnosing']);
        $this->assertSame(4.0, $stages['in_progress']);
        $this->assertSame(4.0, $stages['awaiting_parts']);
        $this->assertSame(14.0, $stages['ready']);
        $this->assertSame(100, $turnaround['stages']->sum('share'));

        $slowest = $turnaround['slowest']->sole();

        $this->assertTrue($slowest['job']->is($jobCard));
        $this->assertSame(1.0, $slowest['late']);
        $this->assertContains($slowest['longest'], [JobStatus::InProgress, JobStatus::AwaitingParts]);

        $this->assertSame($technician->name, $turnaround['technicians']->sole()['name']);
        $this->assertSame(0, $turnaround['technicians']->sole()['onTime']);
    }

    public function test_a_job_ready_before_its_promised_time_counts_as_on_time(): void
    {
        $this->travelTo('2027-03-08 08:00');
        $jobCard = JobCard::factory()->create(['promised_at' => '2027-03-08 17:00']);
        $noPromise = JobCard::factory()->create();

        $this->travelTo('2027-03-08 15:00');
        $jobCard->moveTo(JobStatus::Ready);
        $noPromise->moveTo(JobStatus::Delivered);

        $this->travelTo('2027-03-10 09:00');
        $jobCard->moveTo(JobStatus::Delivered);

        $turnaround = Turnaround::for(ReportPeriod::preset('month'));

        $this->assertSame(2, $turnaround['jobs']);
        $this->assertSame(1, $turnaround['promised']);
        $this->assertSame(1, $turnaround['onTime']);
        $this->assertSame(7.0, $turnaround['toReady']);
    }

    public function test_spans_read_in_minutes_hours_or_days(): void
    {
        $this->assertSame('30 min', Turnaround::span(0.5));
        $this->assertSame('7 h', Turnaround::span(7.25));
        $this->assertSame('2.5 days', Turnaround::span(60));
        $this->assertSame('3 days', Turnaround::span(72));
        $this->assertSame('No data', Turnaround::span(null));
    }

    public function test_the_report_page_shows_the_turnaround_section(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->get('/reports')->assertOk()->assertSee('No vehicles were handed back in this period.');

        $this->travelTo(now()->subHours(30));
        $jobCard = JobCard::factory()->create(['promised_at' => now()->addHours(2)]);
        $this->travelBack();
        $jobCard->moveTo(JobStatus::Delivered);

        $this->actingAs($owner)
            ->get('/reports')
            ->assertOk()
            ->assertSee('Average time in each stage')
            ->assertSee('Slowest jobs')
            ->assertSee('28 h late');
    }
}
