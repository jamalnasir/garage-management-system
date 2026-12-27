<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\JobCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QualityCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['garage.quality_items' => "Work finished\nRoad test done\nVehicle clean"]);
    }

    public function test_a_job_cannot_be_marked_ready_without_a_quality_check(): void
    {
        $jobCard = JobCard::factory()->status(JobStatus::InProgress)->create();
        $advisor = User::factory()->create();

        $this->actingAs($advisor)
            ->patch("/job-cards/{$jobCard->number}/status", ['status' => 'ready'])
            ->assertSessionHasErrors('status');

        $this->actingAs($advisor)
            ->patchJson("/job-cards/{$jobCard->number}/status", ['status' => 'delivered'])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'This job needs a quality check before it can be marked ready.']);

        $this->assertSame(JobStatus::InProgress, $jobCard->refresh()->status);

        $this->actingAs($advisor)
            ->patch("/job-cards/{$jobCard->number}/status", ['status' => 'quality_check'])
            ->assertSessionHasNoErrors();

        $this->assertSame(JobStatus::QualityCheck, $jobCard->refresh()->status);
    }

    public function test_passing_every_point_marks_the_vehicle_ready(): void
    {
        $technician = User::factory()->technician()->create();
        $jobCard = JobCard::factory()->status(JobStatus::QualityCheck)->assignedTo($technician)->create();

        $this->actingAs($technician)->get("/job-cards/{$jobCard->number}/quality-check")->assertOk()->assertSee('Road test done');

        $this->actingAs($technician)
            ->put("/job-cards/{$jobCard->number}/quality-check", ['results' => ['ok', 'ok', 'na']])
            ->assertRedirect(route('job-cards.show', $jobCard));

        $jobCard->refresh();

        $this->assertSame(JobStatus::Ready, $jobCard->status);
        $this->assertTrue($jobCard->qualityCheck->isPassed());
        $this->assertTrue($jobCard->qualityCheck->checkedBy->is($technician));

        $this->actingAs(User::factory()->create())
            ->patch("/job-cards/{$jobCard->number}/status", ['status' => 'delivered'])
            ->assertSessionHasNoErrors();

        $this->assertSame(JobStatus::Delivered, $jobCard->refresh()->status);
    }

    public function test_a_problem_sends_the_job_back_to_in_progress(): void
    {
        $jobCard = JobCard::factory()->status(JobStatus::QualityCheck)->create();

        $this->actingAs(User::factory()->create())
            ->put("/job-cards/{$jobCard->number}/quality-check", [
                'results' => ['ok', 'problem', 'ok'],
                'notes' => 'Brake pedal feels soft.',
            ])
            ->assertRedirect();

        $jobCard->refresh();

        $this->assertSame(JobStatus::InProgress, $jobCard->status);
        $this->assertFalse($jobCard->qualityCheck->isPassed());
        $this->assertTrue($jobCard->events()->get()->contains(fn ($event) => str_contains((string) $event->body, 'Road test done')));

        $this->actingAs(User::factory()->create())
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('Brake pedal feels soft.');
    }

    public function test_every_point_must_be_answered(): void
    {
        $jobCard = JobCard::factory()->status(JobStatus::QualityCheck)->create();

        $this->actingAs(User::factory()->create())
            ->put("/job-cards/{$jobCard->number}/quality-check", ['results' => ['ok', 'ok']])
            ->assertSessionHasErrors('results');

        $this->assertNull($jobCard->refresh()->qualityCheck);
    }

    public function test_the_owner_can_switch_the_rule_off(): void
    {
        config(['garage.require_quality_check' => false]);

        $jobCard = JobCard::factory()->status(JobStatus::InProgress)->create();

        $this->actingAs(User::factory()->create())
            ->patch("/job-cards/{$jobCard->number}/status", ['status' => 'ready'])
            ->assertSessionHasNoErrors();

        $this->assertSame(JobStatus::Ready, $jobCard->refresh()->status);
    }

    public function test_a_technician_cannot_quality_check_someone_elses_job(): void
    {
        $jobCard = JobCard::factory()->status(JobStatus::QualityCheck)->create();

        $this->actingAs(User::factory()->technician()->create())
            ->put("/job-cards/{$jobCard->number}/quality-check", ['results' => ['ok', 'ok', 'ok']])
            ->assertForbidden();
    }
}
