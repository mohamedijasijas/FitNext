<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Services\WorkoutProgressService;
use App\Services\WorkoutScheduleService;
use App\Services\WorkoutSessionService;
use Illuminate\Http\Request;

class WorkoutProgressController
{
    public function __construct(private WorkoutProgressService $reports, private WorkoutSessionService $sessions, private WorkoutScheduleService $schedules) {}

    private function input(Request $request, Gym $gym): array
    {
        $data = $request->validate(['from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        [$from, $to] = $this->reports->range($gym, $data);
        return [$from, $to, (int) ($data['page'] ?? 1)];
    }
    private function render(Request $request, Gym $gym, int $memberId, string $type, ?int $exerciseId = null)
    {
        [$from, $to, $page] = $this->input($request, $gym);
        $meta = ['from' => $from, 'to' => $to, 'timezone' => $gym->timezone, 'performance_scope' => 'completed_sessions'];
        if ($type === 'exercise') {
            $result = $this->reports->exercise($gym, $memberId, $exerciseId, $from, $to, $page);
            return response()->json(['data' => $result['data'], 'meta' => $meta + $result['pagination']]);
        }
        $data = $type === 'summary' ? $this->reports->summary($gym, $memberId, $from, $to) : $this->reports->exercises($gym, $memberId, $from, $to);
        if ($type === 'exercises') {
            $meta += ['current_page' => $page, 'last_page' => max(1, (int) ceil(count($data) / 20)), 'total' => count($data), 'per_page' => 20];
            $data = array_slice($data, ($page - 1) * 20, 20);
        }
        return response()->json(['data' => $data, 'meta' => $meta]);
    }
    public function mine(Request $request, Gym $gym)
    {
        return $this->render($request, $gym, $this->sessions->member($gym, $request->user())->id, 'summary');
    }
    public function myExercises(Request $request, Gym $gym)
    {
        return $this->render($request, $gym, $this->sessions->member($gym, $request->user())->id, 'exercises');
    }
    public function myExercise(Request $request, Gym $gym, int $exerciseId)
    {
        return $this->render($request, $gym, $this->sessions->member($gym, $request->user())->id, 'exercise', $exerciseId);
    }
    public function staff(Request $request, Gym $gym, int $memberId)
    {
        $this->schedules->authorize($gym, $request->user(), $memberId); return $this->render($request, $gym, $memberId, 'summary');
    }
    public function staffExercises(Request $request, Gym $gym, int $memberId)
    {
        $this->schedules->authorize($gym, $request->user(), $memberId); return $this->render($request, $gym, $memberId, 'exercises');
    }
    public function staffExercise(Request $request, Gym $gym, int $memberId, int $exerciseId)
    {
        $this->schedules->authorize($gym, $request->user(), $memberId); return $this->render($request, $gym, $memberId, 'exercise', $exerciseId);
    }
}
