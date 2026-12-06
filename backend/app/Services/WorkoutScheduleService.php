<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\MemberPlanVersion;
use App\Models\User;
use App\Models\WorkoutSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutScheduleService
{
    public function __construct(private MemberPlanService $plans) {}

    public function today(Gym $gym): string { return CarbonImmutable::now($gym->timezone)->toDateString(); }

    public function range(string $from, string $to): void
    {
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to), false);
        if ($days < 0 || $days > 30) {
            throw ValidationException::withMessages(['to' => ['Select an ordered date range of at most 31 days.']]);
        }
    }

    public function query(Gym $gym, int $memberId)
    {
        return WorkoutSchedule::where('gym_id', $gym->id)->where('member_id', $memberId);
    }

    public function authorize(Gym $gym, User $user, int $memberId): void
    {
        $this->plans->authorizedPlan($gym, $user, $memberId);
    }

    public function save(Gym $gym, User $user, int $memberId, string $date, array $input): WorkoutSchedule
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $date, $input): WorkoutSchedule {
            $plan = $this->plans->authorizedPlan($gym, $user, $memberId, true);
            abort_unless($plan, 409, 'Assign and activate a personal plan first.');
            abort_if($date < $this->today($gym), 409, 'Past schedule dates cannot be changed.');
            $row = $this->query($gym, $memberId)->whereDate('workout_date', $date)->first();
            abort_unless(($row?->revision ?? 0) === (int) $input['revision'], 409, 'Schedule changed. Reload its revision.');
            $version = $this->plans->current($gym, $memberId);
            abort_unless($version && $version->id === (int) $input['version_id'], 409, 'Schedule the currently active published version.');
            $this->plans->eligible($gym, $memberId, $version);
            $position = (int) $input['day_position'];
            abort_unless(isset($version->snapshot['days'][$position - 1]), 422, 'Day position does not exist in this plan.');
            $values = ['version_id' => $version->id, 'day_position' => $position, 'notes' => $input['notes'] ?? null,
                'status' => 'scheduled', 'updated_by' => $user->id, 'revision' => ($row?->revision ?? 0) + 1];
            if ($row) { $row->update($values); }
            else { $row = WorkoutSchedule::create($values + ['gym_id' => $gym->id, 'member_id' => $memberId, 'workout_date' => $date]); }

            return $row;
        }, 3);
    }

    public function cancel(Gym $gym, User $user, int $memberId, string $date, int $revision): WorkoutSchedule
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $date, $revision): WorkoutSchedule {
            $this->plans->authorizedPlan($gym, $user, $memberId, true);
            abort_if($date < $this->today($gym), 409, 'Past schedule dates cannot be changed.');
            $row = $this->query($gym, $memberId)->whereDate('workout_date', $date)->firstOrFail();
            if ($row->status === 'cancelled') { return $row; }
            abort_unless($row->revision === $revision, 409, 'Schedule changed. Reload its revision.');
            $row->update(['status' => 'cancelled', 'revision' => $row->revision + 1, 'updated_by' => $user->id]);

            return $row;
        }, 3);
    }

    public function summary(WorkoutSchedule $row): array
    {
        return ['id' => $row->id, 'date' => $row->workout_date->format('Y-m-d'), 'version_id' => $row->version_id,
            'day_position' => $row->day_position, 'status' => $row->status, 'revision' => $row->revision, 'notes' => $row->notes];
    }

    public function workout(Gym $gym, int $memberId, string $date): array
    {
        $row = $this->query($gym, $memberId)->whereDate('workout_date', $date)->first();
        $result = ['date' => $date, 'timezone' => $gym->timezone, 'state' => 'unscheduled', 'schedule' => null, 'workout' => null];
        if (! $row) { return $result; }
        $result['schedule'] = $this->summary($row);
        if ($row->status === 'cancelled') { $result['state'] = 'cancelled'; return $result; }
        $version = $this->plans->current($gym, $memberId);
        if (! $version || $version->id !== $row->version_id) { $result['state'] = 'needs_reschedule'; return $result; }
        try { $this->plans->eligible($gym, $memberId, $version); }
        catch (ValidationException $exception) { $result['state'] = 'requires_review'; return $result; }
        $day = $version->snapshot['days'][$row->day_position - 1] ?? null;
        if (! $day) { $result['state'] = 'needs_reschedule'; return $result; }
        $result['state'] = ($day['is_rest_day'] ?? false) ? 'rest_day' : 'workout';
        $result['workout'] = ['version_id' => $version->id, 'version_no' => $version->version_no, 'plan_name' => $version->name, 'day' => $day];

        return $result;
    }
}
