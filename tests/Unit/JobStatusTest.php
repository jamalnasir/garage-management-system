<?php

namespace Tests\Unit;

use App\Enums\JobStatus;
use PHPUnit\Framework\TestCase;

class JobStatusTest extends TestCase
{
    public function test_delivered_and_cancelled_jobs_are_closed(): void
    {
        $this->assertFalse(JobStatus::Delivered->isOpen());
        $this->assertFalse(JobStatus::Cancelled->isOpen());
        $this->assertTrue(JobStatus::AwaitingParts->isOpen());
    }

    public function test_the_board_columns_follow_the_order_of_work(): void
    {
        $this->assertSame(
            ['checked_in', 'diagnosing', 'awaiting_approval', 'awaiting_parts', 'in_progress', 'quality_check', 'ready'],
            array_map(fn (JobStatus $status) => $status->value, JobStatus::open()),
        );
    }

    public function test_each_stage_knows_the_usual_next_one(): void
    {
        $this->assertSame(JobStatus::Diagnosing, JobStatus::CheckedIn->next());
        $this->assertSame(JobStatus::InProgress, JobStatus::AwaitingApproval->next());
        $this->assertSame(JobStatus::InProgress, JobStatus::AwaitingParts->next());
        $this->assertSame(JobStatus::Delivered, JobStatus::Ready->next());
        $this->assertNull(JobStatus::Delivered->next());
        $this->assertNull(JobStatus::Cancelled->next());
        $this->assertSame(JobStatus::InProgress, JobStatus::AwaitingParts->step());
    }
}
