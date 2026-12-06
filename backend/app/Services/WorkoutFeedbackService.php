<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymPerson;
use App\Models\User;
use App\Models\WorkoutFeedback;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutFeedbackService
{
    public function __construct(private WorkoutSessionService $sessions, private GymAssetsAccess $access) {}

    public function query(Gym $gym, int $memberId, int $sessionId)
    {
        return WorkoutFeedback::where('gym_id', $gym->id)->where('member_id', $memberId)->where('session_id', $sessionId);
    }

    public function mine(Gym $gym, User $user, int $sessionId): ?WorkoutFeedback
    {
        $member = $this->sessions->member($gym, $user);
        $this->sessions->query($gym, $member->id)->findOrFail($sessionId);
        return $this->query($gym, $member->id, $sessionId)->first();
    }

    public function save(Gym $gym, User $user, int $sessionId, array $input): WorkoutFeedback
    {
        return DB::transaction(function () use ($gym, $user, $sessionId, $input): WorkoutFeedback {
            $member = $this->sessions->member($gym, $user, true);
            $session = $this->sessions->query($gym, $member->id)->findOrFail($sessionId);
            abort_unless(in_array($session->status, ['completed', 'abandoned'], true), 409, 'Finish or abandon the session before submitting feedback.');
            $feedback = $this->query($gym, $member->id, $sessionId)->first();
            abort_unless(($feedback?->revision ?? 0) === (int) $input['revision'], 409, 'Feedback changed. Reload its revision.');
            abort_if($feedback && $feedback->status === 'reviewed', 409, 'Reviewed feedback is final.');
            if ((bool) $input['needs_help'] && trim($input['comment'] ?? '') === '') {
                throw ValidationException::withMessages(['comment' => ['Explain what you would like the trainer to help with.']]);
            }
            $values = ['difficulty' => $input['difficulty'], 'effort' => (int) $input['effort'], 'needs_help' => (bool) $input['needs_help'],
                'comment' => $input['comment'] ?? null, 'revision' => ($feedback?->revision ?? 0) + 1];
            if ($feedback) { $feedback->update($values); }
            else { $feedback = WorkoutFeedback::create($values + ['gym_id' => $gym->id, 'member_id' => $member->id, 'session_id' => $sessionId, 'status' => 'pending']); }
            return $feedback;
        }, 3);
    }

    private function staffSession(Gym $gym, User $user, int $memberId, int $sessionId, bool $lock = false): WorkoutSession
    {
        $actor = $this->access->actor($gym, $user, $lock); $this->access->member($gym, $memberId, $actor);
        return $this->sessions->query($gym, $memberId)->findOrFail($sessionId);
    }

    public function staffShow(Gym $gym, User $user, int $memberId, int $sessionId): ?WorkoutFeedback
    {
        $this->staffSession($gym, $user, $memberId, $sessionId);
        return $this->query($gym, $memberId, $sessionId)->first();
    }

    public function review(Gym $gym, User $user, int $memberId, int $sessionId, int $revision, string $reply): WorkoutFeedback
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $sessionId, $revision, $reply): WorkoutFeedback {
            $this->staffSession($gym, $user, $memberId, $sessionId, true);
            $feedback = $this->query($gym, $memberId, $sessionId)->firstOrFail();
            abort_unless($feedback->revision === $revision && $feedback->status === 'pending', 409, 'Feedback changed or was already reviewed. Reload it.');
            $feedback->update(['reply' => $reply, 'status' => 'reviewed', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'revision' => $feedback->revision + 1]);
            return $feedback;
        }, 3);
    }

    public function queue(Gym $gym, User $user, array $filters)
    {
        $actor = $this->access->actor($gym, $user);
        $members = GymPerson::where('gym_id', $gym->id)->where('status', 'active')->whereJsonContains('roles', 'member')
            ->whereHas('user', fn ($query) => $query->where('is_active', true));
        if (! $actor->hasAnyRole(['owner', 'admin'])) {
            $members->whereHas('trainerLink', fn ($query) => $query->where('gym_id', $gym->id)->where('trainer_id', $actor->id));
        }
        $query = WorkoutFeedback::where('gym_id', $gym->id)->whereIn('member_id', $members->select('id'))
            ->where('status', $filters['status'] ?? 'pending');
        if (array_key_exists('needs_help', $filters)) { $query->where('needs_help', (bool) $filters['needs_help']); }
        return $query->orderByDesc('needs_help')->orderBy('created_at')->orderBy('id')->paginate(20);
    }

    public function data(WorkoutFeedback $feedback, bool $detail = true): array
    {
        $data = ['id' => $feedback->id, 'session_id' => $feedback->session_id, 'member_id' => $feedback->member_id, 'difficulty' => $feedback->difficulty,
            'effort' => $feedback->effort, 'needs_help' => $feedback->needs_help, 'status' => $feedback->status, 'revision' => $feedback->revision,
            'created_at' => $feedback->created_at?->toIso8601String(), 'updated_at' => $feedback->updated_at?->toIso8601String(), 'reviewed_at' => $feedback->reviewed_at?->toIso8601String()];
        if ($detail) { $data += ['comment' => $feedback->comment, 'reply' => $feedback->reply, 'reviewed_by' => $feedback->reviewed_by]; }
        return $data;
    }
}
