<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'customer_id' => fn (array $attributes) => Vehicle::find($attributes['vehicle_id'])->customer_id,
            'scheduled_at' => now()->addDays(3)->setTime(10, 0),
            'reason' => fake()->randomElement([
                'Full service',
                'Oil change and brake check',
                'Air conditioning not cooling',
                'Timing belt replacement',
                'Pre-purchase inspection',
            ]),
        ];
    }
}
