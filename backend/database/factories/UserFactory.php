<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'email_verified_at' => null, 'password' => 'StrongPass123', 'is_active' => true, 'auth_version' => 1, 'remember_token' => Str::random(10)];
    }
}
