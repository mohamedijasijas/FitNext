<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WeeklyScheduleService
{
    public function __construct(private WorkoutScheduleService $schedules, private MemberPlanService $plans) {}

    private function prepare(Gym $gym, User $user, int $memberId, array $input, bool $lock = false): array
    {
        $this->plans->authorizedPlan($gym, $user, $memberId, $lock);
        $this->schedules->range($input['from'], $input['to']);
        abort_if($input['from'] < $this->schedules->today($gym), 409, 'Weekly patterns cannot change past dates.');
        $version = $this->plans->current($gym, $memberId);
        abort_unless($version && $version->id === (int) $input['version_id'], 409, 'Select the member’s current active published version.');
        $this->plans->eligible($gym, $memberId, $version);
        $mapping = [];
        foreach ($input['pattern'] as $item) {
            $position = (int) $item['day_position'];
            abort_unless(isset($version->snapshot['days'][$position - 1]), 422, 'Pattern references a day position missing from the active plan.');
            $mapping[(int) $item['weekday']] = $position;
        }
        $existing = $this->schedules->query($gym, $memberId)->whereDate('workout_date', '>=', $input['from'])
            ->whereDate('workout_date', '<=', $input['to'])->get()->keyBy(fn ($row) => $row->workout_date->format('Y-m-d'));
        $dates = []; $conflicts = [];
        for ($day = CarbonImmutable::parse($input['from'], $gym->timezone); $day->toDateString() <= $input['to']; $day = $day->addDay()) {
            $position = $mapping[$day->dayOfWeekIso] ?? null;
            if ($position === null) { continue; }
            $date = $day->toDateString(); $entry = $version->snapshot['days'][$position - 1];
            $dates[] = ['date' => $date, 'weekday' => $day->dayOfWeekIso, 'day_position' => $position,
                'day_name' => $entry['name'], 'is_rest_day' => (bool) ($entry['is_rest_day'] ?? false)];
            if ($row = $existing->get($date)) { $conflicts[] = ['date' => $date, 'schedule_id' => $row->id, 'revision' => $row->revision, 'status' => $row->status]; }
        }
        if ($dates === []) { throw ValidationException::withMessages(['pattern' => ['No selected weekdays occur in the requested date range.']]); }
        return ['version_id' => $version->id, 'from' => $input['from'], 'to' => $input['to'], 'timezone' => $gym->timezone,
            'dates' => $dates, 'count' => count($dates), 'conflicts' => $conflicts, 'can_create' => $conflicts === []];
    }

    public function preview(Gym $gym, User $user, int $memberId, array $input): array
    {
        return $this->prepare($gym, $user, $memberId, $input);
    }

    public function create(Gym $gym, User $user, int $memberId, array $input): array
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $input): array {
            $prepared = $this->prepare($gym, $user, $memberId, $input, true);
            abort_unless($prepared['can_create'], 409, 'At least one date already has a schedule, including cancelled dates. No dates were created. Preview conflicts first.');
            $rows = [];
            foreach ($prepared['dates'] as $day) {
                $row = $this->schedules->save($gym, $user, $memberId, $day['date'], ['revision' => 0,
                    'version_id' => $prepared['version_id'], 'day_position' => $day['day_position'], 'notes' => $input['notes'] ?? null]);
                $rows[] = $this->schedules->summary($row);
            }
            return ['version_id' => $prepared['version_id'], 'timezone' => $prepared['timezone'], 'from' => $prepared['from'], 'to' => $prepared['to'],
                'created_count' => count($rows), 'schedules' => $rows];
        }, 3);
    }
}
