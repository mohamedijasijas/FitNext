<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\MemberPlanVersion;
use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutSessionService
{
    public function __construct(private WorkoutScheduleService $schedules, private MemberPlanService $plans) {}

    public function member(Gym $gym, User $user, bool $lock = false): GymMembership
    {
        $query = Gym::whereKey($gym->id);
        $current = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        abort_unless($current->status === 'active' && $user->fresh()?->is_active, 403);
        return GymMembership::where('gym_id', $gym->id)->where('user_id', $user->id)->where('status', 'active')
            ->whereJsonContains('roles', 'member')->firstOrFail();
    }

    public function query(Gym $gym, int $memberId)
    {
        return WorkoutSession::where('gym_id', $gym->id)->where('member_id', $memberId);
    }

    public function start(Gym $gym, User $user, int $scheduleId, int $scheduleRevision): WorkoutSession
    {
        return DB::transaction(function () use ($gym, $user, $scheduleId, $scheduleRevision): WorkoutSession {
            $member = $this->member($gym, $user, true);
            $existing = $this->query($gym, $member->id)->where('schedule_id', $scheduleId)->first();
            if ($existing) { return $existing; }
            $schedule = $this->schedules->query($gym, $member->id)->findOrFail($scheduleId);
            abort_unless($schedule->revision === $scheduleRevision, 409, 'Schedule changed. Reload before starting.');
            abort_unless($schedule->workout_date->format('Y-m-d') === $this->schedules->today($gym), 409, 'Only today’s workout can be started.');
            abort_if($this->query($gym, $member->id)->where('status', 'in_progress')->exists(), 409, 'Finish or abandon the current session first.');
            $delivery = $this->schedules->workout($gym, $member->id, $schedule->workout_date->format('Y-m-d'));
            abort_unless($delivery['state'] === 'workout', 409, 'This workout is not ready to start. Check schedule and plan review state.');
            $results = [];
            foreach ($delivery['workout']['day']['exercises'] as $i => $entry) {
                foreach ($entry['sets'] as $j => $set) {
                    $results[] = ['exercise_position' => $i + 1, 'set_position' => $j + 1, 'status' => 'pending',
                        'reps' => null, 'duration_seconds' => null, 'weight' => null, 'weight_unit' => null, 'weight_mode' => null, 'notes' => null];
                }
            }
            return WorkoutSession::create(['gym_id' => $gym->id, 'member_id' => $member->id, 'schedule_id' => $schedule->id,
                'schedule_revision' => $schedule->revision, 'version_id' => $schedule->version_id, 'workout_date' => $schedule->workout_date,
                'timezone' => $gym->timezone, 'status' => 'in_progress', 'active_slot' => 1, 'revision' => 1,
                'workout_snapshot' => $delivery['workout'], 'set_results' => $results, 'started_at' => now()]);
        }, 3);
    }

    private function revision(WorkoutSession $session, int $revision): void
    {
        abort_unless($session->revision === $revision, 409, 'Session changed. Reload its revision.');
    }

    public function eligible(Gym $gym, WorkoutSession $session): void
    {
        $version = MemberPlanVersion::whereIn('plan_id', \App\Models\MemberPlan::where('gym_id', $gym->id)->where('member_id', $session->member_id)->select('id'))->find($session->version_id);
        abort_unless($version && $version->status === 'published', 409, 'Session plan is unavailable.');
        $this->plans->eligible($gym, $session->member_id, $version);
        app(SessionAlternativeGuard::class)->validateSession($gym, $session);
    }

    public function record(Gym $gym, User $user, int $sessionId, int $exercisePosition, int $setPosition, array $input): WorkoutSession
    {
        return DB::transaction(function () use ($gym, $user, $sessionId, $exercisePosition, $setPosition, $input): WorkoutSession {
            $member = $this->member($gym, $user, true);
            $session = $this->query($gym, $member->id)->findOrFail($sessionId);
            abort_unless($session->status === 'in_progress', 409, 'Closed sessions cannot be changed.');
            $this->revision($session, (int) $input['revision']); $this->eligible($gym, $session);
            $target = $session->workout_snapshot['day']['exercises'][$exercisePosition - 1]['sets'][$setPosition - 1] ?? null;
            abort_unless($target, 404, 'Set does not exist in this session.');
            $result = $this->result($target, $input);
            $rows = $session->set_results;
            foreach ($rows as &$row) {
                if ($row['exercise_position'] === $exercisePosition && $row['set_position'] === $setPosition) { $row = $result + ['exercise_position' => $exercisePosition, 'set_position' => $setPosition]; break; }
            } unset($row);
            $session->update(['set_results' => $rows, 'revision' => $session->revision + 1]);
            return $session;
        }, 3);
    }

    private function result(array $target, array $input): array
    {
        $bad = fn (string $field, string $message) => throw ValidationException::withMessages([$field => [$message]]);
        $result = ['status' => $input['status'], 'reps' => null, 'duration_seconds' => null, 'weight' => null,
            'weight_unit' => null, 'weight_mode' => null, 'notes' => $input['notes'] ?? null];
        if ($input['status'] === 'skipped') {
            foreach (['reps', 'duration_seconds', 'weight', 'weight_unit', 'weight_mode'] as $key) {
                if (isset($input[$key])) { $bad($key, 'Skipped sets cannot contain performance values.'); }
            }
            if (trim($result['notes'] ?? '') === '') { $bad('notes', 'Explain why the set was skipped.'); }
            return $result;
        }
        if ($target['target_type'] === 'reps') {
            if (! isset($input['reps']) || isset($input['duration_seconds'])) { $bad('reps', 'Record reps only for this set.'); }
            $result['reps'] = (int) $input['reps'];
        } else {
            if (! isset($input['duration_seconds']) || isset($input['reps'])) { $bad('duration_seconds', 'Record duration only for this set.'); }
            $result['duration_seconds'] = (int) $input['duration_seconds'];
        }
        if (isset($input['weight'])) {
            if (! isset($input['weight_unit']) || ! in_array($input['weight_mode'] ?? null, ['total', 'per_hand', 'assistance'], true)) {
                $bad('weight', 'Numeric weight requires kg/lb and total/per_hand/assistance basis.');
            }
            $result['weight'] = number_format((float) $input['weight'], 2, '.', '');
            $result['weight_unit'] = $input['weight_unit']; $result['weight_mode'] = $input['weight_mode'];
        } else {
            if (isset($input['weight_unit']) || (isset($input['weight_mode']) && $input['weight_mode'] !== 'bodyweight')) { $bad('weight', 'Supply weight or use bodyweight without a unit.'); }
            $result['weight_mode'] = $input['weight_mode'] ?? null;
        }
        return $result;
    }

    public function close(Gym $gym, User $user, int $sessionId, int $revision, string $status, ?string $notes): WorkoutSession
    {
        return DB::transaction(function () use ($gym, $user, $sessionId, $revision, $status, $notes): WorkoutSession {
            $member = $this->member($gym, $user, true);
            $session = $this->query($gym, $member->id)->findOrFail($sessionId);
            if ($session->status === $status) { return $session; }
            abort_unless($session->status === 'in_progress', 409, 'Session is already closed.');
            $this->revision($session, $revision);
            if ($status === 'completed') {
                $this->eligible($gym, $session);
                $rows = collect($session->set_results);
                abort_if($rows->contains('status', 'pending') || ! $rows->contains('status', 'completed'), 422, 'Resolve every set and complete at least one set before finishing.');
            }
            $session->update(['status' => $status, 'active_slot' => null, 'notes' => $notes, 'ended_at' => now(), 'revision' => $session->revision + 1]);
            return $session;
        }, 3);
    }

    public function summary(WorkoutSession $session): array
    {
        return ['id' => $session->id, 'schedule_id' => $session->schedule_id, 'version_id' => $session->version_id,
            'date' => $session->workout_date->format('Y-m-d'), 'timezone' => $session->timezone, 'status' => $session->status,
            'revision' => $session->revision, 'started_at' => $session->started_at?->toIso8601String(), 'ended_at' => $session->ended_at?->toIso8601String()];
    }
    public function detail(WorkoutSession $session): array
    {
        return $this->summary($session) + ['schedule_revision' => $session->schedule_revision, 'workout' => $session->workout_snapshot,
            'sets' => $session->set_results, 'notes' => $session->notes,
            'substitutions' => \App\Models\SessionSubstitution::where('session_id', $session->id)->orderBy('exercise_position')->get()->map(fn ($change) => [
                'exercise_position' => $change->exercise_position, 'source_exercise_id' => $change->source_exercise_id,
                'alternative_exercise_id' => $change->alternative_exercise_id, 'reason' => $change->reason, 'notes' => $change->notes,
                'changed_at' => $change->changed_at?->toIso8601String(), 'original_entry' => $change->original_entry, 'replacement_entry' => $change->replacement_entry,
            ])->all()];
    }
}
