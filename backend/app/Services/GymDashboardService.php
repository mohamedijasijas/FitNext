<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymPerson;
use App\Models\MemberPlan;
use App\Models\MemberPlanActivation;
use App\Models\User;
use App\Models\WorkoutFeedback;
use App\Models\WorkoutSchedule;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class GymDashboardService
{
    private const SESSION_COLUMNS = ['id', 'member_id', 'schedule_id', 'version_id', 'workout_date', 'timezone', 'status', 'revision', 'started_at', 'ended_at'];
    public function __construct(private WorkoutSessionService $sessions, private WorkoutScheduleService $schedules,
        private MemberPlanService $plans, private WorkoutProgressService $progress, private WorkoutFeedbackService $feedback, private GymAssetsAccess $access) {}

    private function gymData(Gym $gym): array
    {
        return ['id' => $gym->id, 'name' => $gym->name, 'timezone' => $gym->timezone];
    }

    public function member(Gym $gym, User $user): array
    {
        $member = $this->sessions->member($gym, $user);
        $today = $this->schedules->today($gym);
        $version = $this->plans->current($gym, $member->id); $plan = null;
        if ($version) {
            $review = false;
            try { $this->plans->eligible($gym, $member->id, $version); }
            catch (ValidationException $exception) { $review = true; }
            $plan = ['version_id' => $version->id, 'version_no' => $version->version_no, 'name' => $version->name, 'requires_review' => $review];
        }
        $delivery = $this->schedules->workout($gym, $member->id, $today);
        $preview = ['date' => $delivery['date'], 'state' => $delivery['state'], 'schedule' => $delivery['schedule'], 'day' => null];
        if ($delivery['workout']) {
            $day = $delivery['workout']['day'];
            $preview['day'] = ['name' => $day['name'], 'is_rest_day' => (bool) ($day['is_rest_day'] ?? false), 'exercise_count' => count($day['exercises'])];
        }
        $active = $this->sessions->query($gym, $member->id)->where('status', 'in_progress')->select(self::SESSION_COLUMNS)->first();
        $from = CarbonImmutable::parse($today)->subDays(6)->toDateString();
        $feedback = WorkoutFeedback::where('gym_id', $gym->id)->where('member_id', $member->id);
        return ['gym' => $this->gymData($gym), 'today' => $today, 'plan' => $plan, 'today_workout' => $preview,
            'active_session' => $active ? $this->sessions->summary($active) : null,
            'progress_last_7_days' => ['from' => $from, 'to' => $today, 'data' => $this->progress->summary($gym, $member->id, $from, $today)],
            'feedback' => ['pending_count' => (clone $feedback)->where('status', 'pending')->count(),
                'reviewed_count' => (clone $feedback)->where('status', 'reviewed')->count(),
                'recent' => (clone $feedback)->orderByDesc('updated_at')->orderByDesc('id')->limit(5)->get()->map(fn ($row) => $this->feedback->data($row, false))->all()]];
    }

    public function staff(Gym $gym, User $user): array
    {
        $actor = $this->access->actor($gym, $user);
        $manager = $actor->hasAnyRole(['owner', 'admin']);
        $members = GymPerson::where('gym_id', $gym->id)->where('status', 'active')->whereJsonContains('roles', 'member')
            ->whereHas('user', fn ($query) => $query->where('is_active', true));
        if (! $manager) { $members->whereHas('trainerLink', fn ($query) => $query->where('gym_id', $gym->id)->where('trainer_id', $actor->id)); }
        $ids = (clone $members)->select('id'); $today = $this->schedules->today($gym);
        $sessions = WorkoutSession::where('gym_id', $gym->id)->whereIn('member_id', clone $ids)->whereDate('workout_date', $today);
        $feedback = WorkoutFeedback::where('gym_id', $gym->id)->whereIn('member_id', clone $ids)->where('status', 'pending');
        $activePlans = MemberPlan::where('gym_id', $gym->id)->whereIn('member_id', clone $ids)
            ->whereIn('id', MemberPlanActivation::select('plan_id'))->count();
        $memberCount = (clone $members)->count();
        return ['gym' => $this->gymData($gym), 'today' => $today, 'scope' => $manager ? 'gym_members' : 'assigned_members',
            'members' => ['active_count' => $memberCount, 'with_active_plan' => $activePlans, 'without_active_plan' => $memberCount - $activePlans],
            'today_activity' => [
                'scheduled_dates' => WorkoutSchedule::where('gym_id', $gym->id)->whereIn('member_id', clone $ids)->whereDate('workout_date', $today)->where('status', 'scheduled')->count(),
                'sessions' => ['in_progress' => (clone $sessions)->where('status', 'in_progress')->count(),
                    'completed' => (clone $sessions)->where('status', 'completed')->count(), 'abandoned' => (clone $sessions)->where('status', 'abandoned')->count()],
                'recent_sessions' => (clone $sessions)->select(self::SESSION_COLUMNS)->orderByDesc('id')->limit(5)->get()->map(fn ($row) => $this->sessions->summary($row) + ['member_id' => $row->member_id])->all()],
            'feedback' => ['pending_count' => (clone $feedback)->count(), 'needs_help_count' => (clone $feedback)->where('needs_help', true)->count(),
                'next_to_review' => (clone $feedback)->orderByDesc('needs_help')->orderBy('created_at')->orderBy('id')->limit(5)->get()->map(fn ($row) => $this->feedback->data($row, false))->all()]];
    }
}
