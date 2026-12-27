<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Auto Parts',
            'phone' => fake()->e164PhoneNumber(),
            'email' => fake()->boolean(60) ? fake()->unique()->companyEmail() : null,
        ];
    }
}
