<?php

namespace App\Services;

use App\Http\Resources\GymExerciseResource;
use App\Models\Gym;
use App\Models\GymExercise;
use App\Models\GymExerciseAlternative;
use App\Models\GymMedia;
use App\Models\SessionSubstitution;
use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SessionAlternativeService
{
    public function __construct(private WorkoutSessionService $sessions, private SessionAlternativeGuard $guard) {}

    private function pending(WorkoutSession $session, int $position): array
    {
        abort_unless($session->status === 'in_progress', 409, 'Closed sessions cannot be changed.');
        $entry = $session->workout_snapshot['day']['exercises'][$position - 1] ?? null;
        abort_unless($entry, 404, 'Exercise position does not exist.');
        abort_if(SessionSubstitution::where('session_id', $session->id)->where('exercise_position', $position)->exists(), 409, 'This exercise has already been replaced.');
        foreach ($session->set_results as $row) {
            abort_if($row['exercise_position'] === $position && $row['status'] !== 'pending', 409, 'Replace an exercise before logging or skipping any of its sets.');
        }
        return $entry;
    }

    private function snapshot(Gym $gym, GymExercise $exercise): array
    {
        $data = (new GymExerciseResource($exercise))->resolve(Request::create('/'));
        $data = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $data['media_ids'] = GymMedia::where('gym_id', $gym->id)->where('target_type', 'exercise')->where('target_id', $exercise->id)->orderBy('id')->pluck('id')->all();
        return $data;
    }

    public function options(Gym $gym, User $user, int $sessionId, int $position): array
    {
        $member = $this->sessions->member($gym, $user);
        $session = $this->sessions->query($gym, $member->id)->findOrFail($sessionId);
        $entry = $this->pending($session, $position);
        $this->sessions->eligible($gym, $session);
        $result = [];
        $links = GymExerciseAlternative::where('gym_id', $gym->id)->where('exercise_id', $entry['exercise_id'])->orderBy('priority')->orderBy('alternative_id')->get();
        foreach ($links as $link) {
            $target = $this->guard->candidate($gym, $member->id, (int) $entry['exercise_id'], (int) $link->alternative_id);
            if ($target) {
                // Metadata preview only: private media is granted only after selection into the session.
                $result[] = ['alternative_id' => $target->id, 'name' => $target->name, 'primary_muscle' => $target->primary_muscle,
                    'exercise_type' => $target->exercise_type, 'difficulty' => $target->difficulty, 'priority' => $link->priority,
                    'equipment' => $target->equipment->map(fn ($item) => ['id' => $item->id, 'name' => $item->name, 'status' => $item->status])->all()];
            }
        }
        return ['options' => $result, 'session_revision' => $session->revision];
    }

    public function replace(Gym $gym, User $user, int $sessionId, int $position, array $input): WorkoutSession
    {
        return DB::transaction(function () use ($gym, $user, $sessionId, $position, $input): WorkoutSession {
            $member = $this->sessions->member($gym, $user, true);
            $session = $this->sessions->query($gym, $member->id)->findOrFail($sessionId);
            abort_unless($session->revision === (int) $input['revision'], 409, 'Session changed. Reload its revision.');
            $entry = $this->pending($session, $position);
            $this->sessions->eligible($gym, $session);
            $target = $this->guard->candidate($gym, $member->id, (int) $entry['exercise_id'], (int) $input['alternative_id']);
            abort_unless($target, 422, 'Choose an available approved alternative for this member.');
            $replacement = $entry;
            $replacement['notes'] = null;
            $replacement['exercise_id'] = $target->id; $replacement['exercise'] = $this->snapshot($gym, $target);
            // Reps/time, rest, set count and superset order stay fixed. Load is never assumed equivalent.
            foreach ($replacement['sets'] as &$set) {
                foreach (['weight', 'weight_unit', 'weight_mode', 'weight_note'] as $key) { $set[$key] = null; }
            } unset($set);
            $workout = $session->workout_snapshot; $workout['day']['exercises'][$position - 1] = $replacement;
            SessionSubstitution::create(['session_id' => $session->id, 'exercise_position' => $position, 'source_exercise_id' => $entry['exercise_id'],
                'alternative_exercise_id' => $target->id, 'changed_by' => $user->id, 'reason' => $input['reason'], 'notes' => $input['notes'] ?? null,
                'original_entry' => $entry, 'replacement_entry' => $replacement, 'changed_at' => now()]);
            $session->update(['workout_snapshot' => $workout, 'revision' => $session->revision + 1]);
            return $session;
        }, 3);
    }
}
