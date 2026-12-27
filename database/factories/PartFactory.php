<?php

namespace Database\Factories;

use App\Models\Part;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Part>
 */
class PartFactory extends Factory
{
    public function definition(): array
    {
        $cost = fake()->numberBetween(4, 120) * 100;

        return [
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'sku' => fake()->unique()->bothify('??-#####'),
            'cost_price' => $cost,
            'sell_price' => (int) round($cost * 1.35, -1),
            'on_hand' => 0,
            'reorder_level' => null,
        ];
    }

    public function stocked(float $onHand, ?float $reorderLevel = null): static
    {
        return $this->state(['on_hand' => $onHand, 'reorder_level' => $reorderLevel]);
    }
}
