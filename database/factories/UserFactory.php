<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->e164PhoneNumber(),
            'role' => Role::Advisor,
            'is_active' => true,
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => null,
        ];
    }

    public function owner(): static
    {
        return $this->state(['role' => Role::Owner]);
    }

    public function technician(): static
    {
        return $this->state(['role' => Role::Technician]);
    }

    public function storekeeper(): static
    {
        return $this->state(['role' => Role::Storekeeper]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
