<?php

namespace App\Enums;

enum JobStatus: string
{
    case CheckedIn = 'checked_in';
    case Diagnosing = 'diagnosing';
    case AwaitingApproval = 'awaiting_approval';
    case AwaitingParts = 'awaiting_parts';
    case InProgress = 'in_progress';
    case QualityCheck = 'quality_check';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::CheckedIn => 'Checked in',
            self::Diagnosing => 'Diagnosis',
            self::AwaitingApproval => 'Waiting for approval',
            self::AwaitingParts => 'Waiting for parts',
            self::InProgress => 'In progress',
            self::QualityCheck => 'Quality check',
            self::Ready => 'Ready for pickup',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * The usual order of work, shown as steps on a job card. Waiting for
     * parts is a pause within the job, not a step of its own.
     *
     * @return list<self>
     */
    public static function steps(): array
    {
        return [
            self::CheckedIn,
            self::Diagnosing,
            self::AwaitingApproval,
            self::InProgress,
            self::QualityCheck,
            self::Ready,
            self::Delivered,
        ];
    }

    /**
     * Where this status sits among the steps.
     */
    public function step(): self
    {
        return $this === self::AwaitingParts ? self::InProgress : $this;
    }

    /**
     * The stage a job normally moves to from here.
     */
    public function next(): ?self
    {
        if ($this === self::AwaitingParts) {
            return self::InProgress;
        }

        $steps = self::steps();
        $position = array_search($this, $steps, true);

        return $position === false ? null : ($steps[$position + 1] ?? null);
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::AwaitingApproval => 'Approval',
            self::AwaitingParts => 'Parts',
            self::Ready => 'Ready',
            default => $this->label(),
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Delivered, self::Cancelled], true);
    }

    /**
     * Stages in which the vehicle takes up space in the workshop. A ready
     * vehicle is parked up waiting for its owner.
     *
     * @return list<self>
     */
    public static function onTheFloor(): array
    {
        return array_values(array_filter(self::open(), fn (self $status) => $status !== self::Ready));
    }

    /**
     * Statuses a vehicle can be in while it is still in the workshop,
     * in the order they appear on the board.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status->isOpen()));
    }
}
