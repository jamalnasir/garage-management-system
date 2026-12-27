<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case Booked = 'booked';
    case Arrived = 'arrived';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Booked',
            self::Arrived => 'Arrived',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'Did not come',
        };
    }
}
