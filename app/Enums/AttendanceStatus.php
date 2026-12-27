<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Leave = 'leave';
    case Sick = 'sick';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'At work',
            self::Leave => 'On leave',
            self::Sick => 'Off sick',
            self::Absent => 'Absent',
        };
    }

    /**
     * Not in the workshop, so their hours cannot be planned against.
     */
    public function isAway(): bool
    {
        return $this !== self::Present;
    }

    /**
     * @return list<self>
     */
    public static function away(): array
    {
        return [self::Leave, self::Sick, self::Absent];
    }
}
