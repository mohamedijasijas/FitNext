<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;

// Uses the existing membership table; identities and roles stay in Module 01.
class GymPerson extends GymMembership
{
    protected $table = 'gym_memberships';

    public function profile(): HasOne
    {
        return $this->hasOne(GymPersonProfile::class, 'membership_id');
    }

    public function trainerLink(): HasOne
    {
        return $this->hasOne(TrainerAssignment::class, 'member_id');
    }
}
