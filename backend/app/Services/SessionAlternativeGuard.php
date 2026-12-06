<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymExercise;
use App\Models\GymExerciseAlternative;
use App\Models\GymExerciseRestriction;
use App\Models\SessionSubstitution;
use App\Models\WorkoutSession;
use Illuminate\Validation\ValidationException;

class SessionAlternativeGuard
{
    public function candidate(Gym $gym, int $memberId, int $sourceId, int $targetId, bool $available = true): ?GymExercise
    {
        if ($sourceId === $targetId || ! GymExerciseAlternative::where('gym_id', $gym->id)->where('exercise_id', $sourceId)->where('alternative_id', $targetId)->exists()) { return null; }
        $source = GymExercise::where('gym_id', $gym->id)->where('status', 'active')->find($sourceId);
        $target = GymExercise::with('equipment')->where('gym_id', $gym->id)->where('status', 'active')->find($targetId);
        if (! $source || ! $target || $source->exercise_type !== $target->exercise_type) { return null; }
        if (GymExerciseRestriction::where('gym_id', $gym->id)->where('member_id', $memberId)->whereIn('exercise_id', [$sourceId, $targetId])->exists()) { return null; }
        foreach ($target->equipment as $item) {
            if ((int) $item->gym_id !== (int) $gym->id || $item->status === 'archived' || ($available && $item->status !== 'available')) { return null; }
        }
        return $target;
    }

    public function validateSession(Gym $gym, WorkoutSession $session): void
    {
        foreach (SessionSubstitution::where('session_id', $session->id)->get() as $change) {
            $target = $this->candidate($gym, (int) $session->member_id, (int) $change->source_exercise_id, (int) $change->alternative_exercise_id, false);
            if (! $target) { throw ValidationException::withMessages(['session' => ['A selected alternative needs trainer review.']]); }
            // Frozen equipment must remain present and unarchived even if catalogue links change later.
            $ids = array_map('intval', array_column($change->replacement_entry['exercise']['equipment'] ?? [], 'id'));
            if (\App\Models\GymEquipment::where('gym_id', $gym->id)->where('status', '!=', 'archived')->whereIn('id', $ids)->count() !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['session' => ['Selected alternative equipment needs review.']]);
            }
        }
    }
}
