<?php

namespace App\Enums;

enum Approval: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for answer',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
        };
    }
}
