<?php

namespace App\Services;

use App\Enums\GymRole;
use App\Models\Gym;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GymOnboardingService
{
    public function create(User $owner, array $data): Gym
    {
        return DB::transaction(function () use ($owner, $data): Gym {
            $gym = Gym::create($data);
            $gym->memberships()->create(['user_id' => $owner->id, 'roles' => [GymRole::Owner->value], 'status' => 'active', 'joined_at' => now()]);

            return $gym;
        });
    }
}
