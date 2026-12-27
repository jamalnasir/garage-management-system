<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'hours' => fake()->randomElement([0.5, 1, 1.5, 2]),
            'price' => fake()->numberBetween(20, 150) * 100,
        ];
    }
}
