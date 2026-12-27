<?php

namespace App\Enums;

enum FuelType: string
{
    case Petrol = 'petrol';
    case Diesel = 'diesel';
    case Hybrid = 'hybrid';
    case PlugInHybrid = 'plug_in_hybrid';
    case Electric = 'electric';
    case Gas = 'gas';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Petrol => 'Petrol',
            self::Diesel => 'Diesel',
            self::Hybrid => 'Hybrid',
            self::PlugInHybrid => 'Plug-in hybrid',
            self::Electric => 'Electric',
            self::Gas => 'LPG or CNG',
            self::Other => 'Other',
        };
    }
}
