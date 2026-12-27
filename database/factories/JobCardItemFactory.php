<?php

namespace Database\Factories;

use App\Enums\Approval;
use App\Enums\ItemKind;
use App\Models\JobCard;
use App\Models\JobCardItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobCardItem>
 */
class JobCardItemFactory extends Factory
{
    private const LABOUR = [
        'Diagnostic check' => 3500,
        'Oil and filter change' => 2500,
        'Replace front brake pads' => 6000,
        'Wheel alignment' => 4500,
        'Air conditioning service' => 7500,
        'Replace clutch assembly' => 22000,
    ];

    public const PARTS = [
        'Engine oil 5W-30, 4 litres' => 4200,
        'Oil filter' => 950,
        'Front brake pad set' => 5400,
        'Air filter' => 1600,
        'Battery 60Ah' => 11500,
        'Coolant, 2 litres' => 1800,
    ];

    public function definition(): array
    {
        return [
            'job_card_id' => JobCard::factory(),
            ...(fake()->boolean() ? $this->labourLine() : $this->partLine()),
        ];
    }

    public function labour(): static
    {
        return $this->state(fn () => $this->labourLine());
    }

    public function part(): static
    {
        return $this->state(fn () => $this->partLine());
    }

    public function approved(): static
    {
        return $this->decided(Approval::Approved);
    }

    public function declined(): static
    {
        return $this->decided(Approval::Declined);
    }

    private function decided(Approval $approval): static
    {
        return $this->state([
            'approval' => $approval,
            'decided_via' => JobCardItem::VIA_STAFF,
            'decided_at' => now(),
        ]);
    }

    private function labourLine(): array
    {
        $description = fake()->randomElement(array_keys(self::LABOUR));

        return [
            'kind' => ItemKind::Labour,
            'description' => $description,
            'quantity' => 1,
            'unit_price' => self::LABOUR[$description],
        ];
    }

    private function partLine(): array
    {
        $description = fake()->randomElement(array_keys(self::PARTS));

        return [
            'kind' => ItemKind::Part,
            'description' => $description,
            'quantity' => fake()->randomElement([1, 1, 1, 2]),
            'unit_price' => self::PARTS[$description],
        ];
    }
}
