<?php

namespace App\Enums;

enum VehicleType: string
{
    case Car = 'car';
    case Suv = 'suv';
    case Van = 'van';
    case Pickup = 'pickup';
    case Truck = 'truck';
    case Motorcycle = 'motorcycle';
    case Bus = 'bus';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Car => 'Car',
            self::Suv => 'SUV or 4x4',
            self::Van => 'Van or people carrier',
            self::Pickup => 'Pickup',
            self::Truck => 'Truck',
            self::Motorcycle => 'Motorcycle or scooter',
            self::Bus => 'Bus or coach',
            self::Other => 'Other',
        };
    }

    public function plural(): string
    {
        return match ($this) {
            self::Car => 'Cars',
            self::Suv => 'SUVs and 4x4s',
            self::Van => 'Vans and people carriers',
            self::Pickup => 'Pickups',
            self::Truck => 'Trucks',
            self::Motorcycle => 'Motorcycles and scooters',
            self::Bus => 'Buses and coaches',
            self::Other => 'Other',
        };
    }
}
