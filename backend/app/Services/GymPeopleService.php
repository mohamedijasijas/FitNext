<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymPerson;
use App\Models\GymPersonProfile;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class GymPeopleService
{
    // All Module 02 mutations acquire the same gym lock, including deactivation.
    // Re-read permissions after locking so an already-revoked actor cannot write.
    public function lockManager(Gym $gym, User $actor): void
    {
        $lockedGym = Gym::whereKey($gym->id)->lockForUpdate()->firstOrFail();
        $membership = GymPerson::where('gym_id', $gym->id)->where('user_id', $actor->id)->first();
        abort_unless($lockedGym->status === 'active' && $actor->fresh()->is_active, 403);
        abort_unless($membership && $membership->status === 'active' && $membership->hasAnyRole(['owner', 'admin']), 403);
    }

    public function person(Gym $gym, int $id, string $role): GymPerson
    {
        return GymPerson::where('gym_id', $gym->id)->whereJsonContains('roles', $role)->findOrFail($id);
    }

    public function editable(GymPerson $person, User $actor): void
    {
        abort_if($person->hasAnyRole(['owner', 'admin']), 403, 'Owner and administrator accounts are managed separately.');
        abort_if($person->user_id === $actor->id, 403, 'Use your own profile settings.');
    }

    public function create(Gym $gym, User $actor, string $role, array $data): GymPerson
    {
        return DB::transaction(function () use ($gym, $actor, $role, $data): GymPerson {
            $this->lockManager($gym, $actor);
            if (isset($data['existing_membership_id'])) {
                $person = GymPerson::where('gym_id', $gym->id)->findOrFail($data['existing_membership_id']);
                $this->editable($person, $actor);
                if ($person->status !== 'active' || ! $person->user->is_active) {
                    throw ValidationException::withMessages(['existing_membership_id' => ['An active account and membership are required.']]);
                }
                if (in_array($role, $person->roles, true)) {
                    throw ValidationException::withMessages(['existing_membership_id' => ['This membership already has that role.']]);
                }
                $person->update(['roles' => array_values(array_unique([...$person->roles, $role]))]);

                return $person;
            }

            // Never attach a global account by email or reset its password.
            if (User::where('email', $data['email'])->exists()) {
                throw ValidationException::withMessages(['email' => ['This email is unavailable. Existing accounts require the invitation workflow.']]);
            }
            try {
                $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            } catch (UniqueConstraintViolationException $exception) {
                throw ValidationException::withMessages(['email' => ['This email is unavailable.']]);
            }
            $person = GymPerson::create(['gym_id' => $gym->id, 'user_id' => $user->id, 'roles' => [$role], 'status' => 'active', 'joined_at' => now()]);
            GymPersonProfile::create([
                'membership_id' => $person->id,
                'display_name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'staff_notes' => $data['staff_notes'] ?? null,
            ]);

            return $person;
        }, 3);
    }

    public function update(Gym $gym, User $actor, int $id, string $role, array $data): GymPerson
    {
        return DB::transaction(function () use ($gym, $actor, $id, $role, $data): GymPerson {
            $this->lockManager($gym, $actor);
            $person = $this->person($gym, $id, $role);
            $this->editable($person, $actor);
            $profile = GymPersonProfile::firstOrNew(['membership_id' => $person->id]);
            $profile->display_name ??= $person->user->name;
            foreach (['name' => 'display_name', 'phone' => 'phone', 'staff_notes' => 'staff_notes'] as $input => $column) {
                if (array_key_exists($input, $data)) {
                    $profile->{$column} = $data[$input];
                }
            }
            $profile->save();

            return $person;
        }, 3);
    }

    public function setTrainer(Gym $gym, User $actor, int $memberId, ?int $trainerId): GymPerson
    {
        return DB::transaction(function () use ($gym, $actor, $memberId, $trainerId): GymPerson {
            $this->lockManager($gym, $actor);
            $member = $this->person($gym, $memberId, 'member');
            $this->editable($member, $actor);
            if ($trainerId !== null) {
                $trainer = $this->person($gym, $trainerId, 'trainer');
                if ($member->status !== 'active' || ! $member->user->is_active || $trainer->status !== 'active' || ! $trainer->user->is_active) {
                    throw ValidationException::withMessages(['trainer_id' => ['Both memberships and accounts must be active.']]);
                }
                if ($member->user_id === $trainer->user_id) {
                    throw ValidationException::withMessages(['trainer_id' => ['A member cannot be their own trainer.']]);
                }
            }
            $this->changeAssignment($gym->id, $member->id, $trainerId, $actor->id, 'manual');

            return $member;
        }, 3);
    }

    public function status(Gym $gym, User $actor, int $id, string $role, string $status): GymPerson
    {
        return DB::transaction(function () use ($gym, $actor, $id, $role, $status): GymPerson {
            $this->lockManager($gym, $actor);
            $person = $this->person($gym, $id, $role);
            $this->editable($person, $actor);
            $person->update(['status' => $status]);
            if ($status === 'inactive') {
                $links = TrainerAssignment::where('gym_id', $gym->id)
                    ->whereNotNull('trainer_id')
                    ->where(fn ($q) => $q->where('member_id', $person->id)->orWhere('trainer_id', $person->id))->get();
                foreach ($links as $link) {
                    $this->changeAssignment($gym->id, $link->member_id, null, $actor->id, 'membership_deactivated');
                }
            }

            return $person;
        }, 3);
    }

    private function changeAssignment(int $gymId, int $memberId, ?int $trainerId, int $actorId, string $reason): void
    {
        $link = TrainerAssignment::firstOrNew(['member_id' => $memberId]);
        $previous = $link->trainer_id;
        if ($previous === $trainerId) {
            return; // A retried request must not create another history event.
        }
        $link->fill(['gym_id' => $gymId, 'trainer_id' => $trainerId, 'assigned_by' => $actorId])->save();
        DB::table('trainer_assignment_events')->insert([
            'gym_id' => $gymId, 'member_id' => $memberId,
            'previous_trainer_id' => $previous, 'trainer_id' => $trainerId,
            'actor_id' => $actorId, 'reason' => $reason, 'created_at' => now(),
        ]);
    }
}
