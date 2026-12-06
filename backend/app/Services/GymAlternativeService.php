<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymExerciseAlternative;
use App\Models\GymExerciseRestriction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GymAlternativeService
{
    public function __construct(private GymAssetsAccess $access) {}

    public function approve(Gym $gym, User $user, int $source, int $target, array $data): GymExerciseAlternative
    {
        return DB::transaction(function () use ($gym, $user, $source, $target, $data): GymExerciseAlternative {
            $actor = $this->access->actor($gym, $user, true);
            $this->access->target($gym, 'exercise', $source, $actor, true);
            $this->access->target($gym, 'exercise', $target, $actor, true);
            if ($source === $target) {
                throw ValidationException::withMessages(['alternative_id' => ['An exercise cannot replace itself.']]);
            }
            $item = GymExerciseAlternative::firstOrNew(['gym_id' => $gym->id, 'exercise_id' => $source, 'alternative_id' => $target]);
            if (! $item->exists && GymExerciseAlternative::where('gym_id', $gym->id)->where('exercise_id', $source)->count() >= 20) {
                throw ValidationException::withMessages(['alternative_id' => ['A maximum of 20 alternatives is allowed per exercise.']]);
            }
            $item->priority ??= 10;
            $item->fill($data);
            $item->approved_by = $user->id;
            $item->approved_at = now();
            $item->save();

            return $item->load('alternative.equipment');
        }, 3);
    }

    public function remove(Gym $gym, User $user, int $source, int $target): void
    {
        DB::transaction(function () use ($gym, $user, $source, $target): void {
            $actor = $this->access->actor($gym, $user, true);
            $this->access->target($gym, 'exercise', $source, $actor);
            $this->access->target($gym, 'exercise', $target, $actor);
            GymExerciseAlternative::where('gym_id', $gym->id)->where('exercise_id', $source)->where('alternative_id', $target)->firstOrFail()->delete();
        }, 3);
    }

    public function restrict(Gym $gym, User $user, int $memberId, int $exerciseId, string $reason): GymExerciseRestriction
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $exerciseId, $reason): GymExerciseRestriction {
            $actor = $this->access->actor($gym, $user, true);
            $this->access->member($gym, $memberId, $actor);
            $this->access->target($gym, 'exercise', $exerciseId, $actor);

            return GymExerciseRestriction::updateOrCreate(
                ['gym_id' => $gym->id, 'member_id' => $memberId, 'exercise_id' => $exerciseId],
                ['reason' => $reason, 'created_by' => $user->id]
            );
        }, 3);
    }

    public function unrestrict(Gym $gym, User $user, int $memberId, int $exerciseId): void
    {
        DB::transaction(function () use ($gym, $user, $memberId, $exerciseId): void {
            $actor = $this->access->actor($gym, $user, true);
            $this->access->member($gym, $memberId, $actor);
            GymExerciseRestriction::where('gym_id', $gym->id)->where('member_id', $memberId)->where('exercise_id', $exerciseId)->firstOrFail()->delete();
        }, 3);
    }
}
