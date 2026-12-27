<?php

namespace App\Enums;

enum ItemKind: string
{
    case Labour = 'labour';
    case Part = 'part';

    public function label(): string
    {
        return match ($this) {
            self::Labour => 'Labour',
            self::Part => 'Part',
        };
    }
}
