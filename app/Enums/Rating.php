<?php

namespace App\Enums;

enum Rating: string
{
    case Good = 'good';
    case Attention = 'attention';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Good',
            self::Attention => 'Needs attention soon',
            self::Critical => 'Needs fixing now',
        };
    }

    public function short(): string
    {
        return match ($this) {
            self::Good => 'Good',
            self::Attention => 'Attention',
            self::Critical => 'Critical',
        };
    }
}
