<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'Password@123',
            'phone' => '9876543210',
            'address' => fake()->streetAddress(),
            'city' => 'Pune',
            'postal_code' => '411001',
            'state' => 'Maharashtra',
            'country' => 'India',
            'remember_token' => Str::random(10),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => 'approved', 'approved_at' => now()]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['status' => 'approved', 'is_admin' => true]);
    }
}
