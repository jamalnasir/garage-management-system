<?php

namespace App\Enums;

/**
 * Why work came back under guarantee.
 */
enum WarrantyCause: string
{
    case Workmanship = 'workmanship';
    case Part = 'part';
    case NotCovered = 'not_covered';

    public function label(): string
    {
        return match ($this) {
            self::Workmanship => 'Our workmanship',
            self::Part => 'A faulty part',
            self::NotCovered => 'Not covered: wear, misuse or a new fault',
        };
    }
}
