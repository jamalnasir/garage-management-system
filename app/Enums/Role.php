<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Advisor = 'advisor';
    case Technician = 'technician';
    case Storekeeper = 'storekeeper';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Advisor => 'Service advisor',
            self::Technician => 'Technician',
            self::Storekeeper => 'Parts and stock',
        };
    }
}
