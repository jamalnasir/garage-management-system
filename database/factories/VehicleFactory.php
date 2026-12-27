<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    private const MODELS = [
        'Toyota' => ['Corolla', 'Yaris', 'Hilux', 'Camry'],
        'Honda' => ['Civic', 'City', 'Accord', 'HR-V'],
        'Suzuki' => ['Swift', 'Alto', 'Cultus', 'Vitara'],
        'Hyundai' => ['Elantra', 'Tucson', 'Sonata'],
        'Kia' => ['Sportage', 'Picanto', 'Sorento'],
        'Nissan' => ['Sunny', 'X-Trail', 'Navara'],
    ];

    public function definition(): array
    {
        $make = fake()->randomElement(array_keys(self::MODELS));

        return [
            'customer_id' => Customer::factory(),
            'registration' => fake()->unique()->bothify('???####'),
            'make' => $make,
            'model' => fake()->randomElement(self::MODELS[$make]),
            'year' => fake()->numberBetween(2008, (int) date('Y')),
            'color' => fake()->randomElement(['White', 'Silver', 'Black', 'Grey', 'Blue', 'Red']),
            'fuel_type' => fake()->randomElement(['petrol', 'petrol', 'diesel', 'hybrid']),
            'transmission' => fake()->randomElement(['manual', 'automatic']),
        ];
    }
}
