<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Models\GymMembership;
use App\Models\GymPerson;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class GymAssetsAccess
{
    public function actor(Gym $gym, User $user, bool $lock = false): GymMembership
    {
        $query = Gym::whereKey($gym->id);
        $currentGym = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        $membership = GymMembership::where('gym_id', $gym->id)->where('user_id', $user->id)->where('status', 'active')->first();
        abort_unless($currentGym->status === 'active' && $user->fresh()?->is_active, 403);
        abort_unless($membership && $membership->hasAnyRole(['owner', 'admin', 'trainer']), 403);

        return $membership;
    }

    public function target(Gym $gym, string $type, int $id, GymMembership $actor, bool $write = false)
    {
        abort_unless(in_array($type, ['exercise', 'equipment'], true), 404);
        $item = $type === 'exercise'
            ? GymExercise::where('gym_id', $gym->id)->findOrFail($id)
            : GymEquipment::where('gym_id', $gym->id)->findOrFail($id);
        $manager = $actor->hasAnyRole(['owner', 'admin']);
        if ($write) {
            abort_if($type === 'equipment' && ! $manager, 403);
            abort_if($item->status === 'archived', 409, 'Restore the item before changing its media or alternatives.');
        } else {
            abort_if($item->status === 'archived' && ! $manager, 404);
        }

        return $item;
    }

    public function member(Gym $gym, int $id, GymMembership $actor): GymPerson
    {
        $member = GymPerson::where('gym_id', $gym->id)->whereJsonContains('roles', 'member')->findOrFail($id);
        if (! $actor->hasAnyRole(['owner', 'admin'])) {
            abort_unless($member->trainerLink()->where('gym_id', $gym->id)->where('trainer_id', $actor->id)->exists(), 404);
        }
        if ($member->status !== 'active' || ! $member->user->is_active) {
            throw ValidationException::withMessages(['member_id' => ['An active member account and membership are required.']]);
        }

        return $member;
    }
}
