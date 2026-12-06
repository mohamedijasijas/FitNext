<?php

namespace Database\Factories;

use App\Models\Gym;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class GymMembershipFactory extends Factory
{
    public function definition(): array
    {
        return ['gym_id' => Gym::factory(), 'user_id' => User::factory(), 'roles' => ['member'], 'status' => 'active', 'joined_at' => now()];
    }
}
