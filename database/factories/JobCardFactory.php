<?php

namespace Database\Factories;

use App\Enums\JobStatus;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobCard>
 */
class JobCardFactory extends Factory
{
    private const COMPLAINTS = [
        'Engine oil and filter change due. Customer also asked for a general check.',
        'Grinding noise from the front wheels when braking.',
        'Air conditioning blows warm air after ten minutes of driving.',
        'Check engine light is on. Car hesitates when accelerating.',
        'Steering pulls to the left. Front tyres wearing unevenly.',
        'Battery drains overnight. Needed a jump start twice this week.',
        'Clutch slips in third and fourth gear.',
        'Coolant leak under the car, temperature gauge climbing in traffic.',
        'Knocking sound from the rear suspension over speed bumps.',
        'Full service before a long trip.',
    ];

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'customer_id' => fn (array $attributes) => Vehicle::find($attributes['vehicle_id'])->customer_id,
            'status' => JobStatus::CheckedIn,
            'complaint' => fake()->randomElement(self::COMPLAINTS),
            'odometer' => fake()->numberBetween(8_000, 240_000),
        ];
    }

    public function status(JobStatus $status): static
    {
        return $this->state([
            'status' => $status,
            'closed_at' => $status->isOpen() ? null : now(),
        ]);
    }

    public function assignedTo(User $technician): static
    {
        return $this->state(['technician_id' => $technician->id]);
    }
}
