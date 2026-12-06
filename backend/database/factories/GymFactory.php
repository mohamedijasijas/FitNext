<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class GymFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->company().' Gym', 'slug' => fake()->unique()->slug(3), 'timezone' => 'Asia/Colombo', 'country_code' => 'LK', 'status' => 'active'];
    }
}
