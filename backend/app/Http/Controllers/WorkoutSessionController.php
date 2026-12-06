<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkoutSetResultRequest;
use App\Models\Gym;
use App\Services\WorkoutSessionService;
use App\Services\WorkoutScheduleService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class WorkoutSessionController
{
    public function __construct(private WorkoutSessionService $service, private WorkoutScheduleService $schedules) {}

    public function start(Request $request, Gym $gym): JsonResponse
    {
        $input = $request->validate(['schedule_id' => ['required', 'integer', 'min:1'], 'schedule_revision' => ['required', 'integer', 'min:1']]);
        return response()->json(['data' => $this->service->detail($this->service->start($gym, $request->user(), (int) $input['schedule_id'], (int) $input['schedule_revision']))]);
    }
    public function show(Request $request, Gym $gym, int $sessionId): JsonResponse
    {
        $member = $this->service->member($gym, $request->user());
        return response()->json(['data' => $this->service->detail($this->service->query($gym, $member->id)->findOrFail($sessionId))]);
    }
    public function record(WorkoutSetResultRequest $request, Gym $gym, int $sessionId, int $exercisePosition, int $setPosition): JsonResponse
    {
        $input = Arr::only($request->validated(), ['revision', 'status', 'reps', 'duration_seconds', 'weight', 'weight_unit', 'weight_mode', 'notes']);
        return response()->json(['data' => $this->service->detail($this->service->record($gym, $request->user(), $sessionId, $exercisePosition, $setPosition, $input))]);
    }
    private function close(Request $request, Gym $gym, int $sessionId, string $status): JsonResponse
    {
        $input = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'notes' => ['nullable', 'string', 'max:2000']]);
        return response()->json(['data' => $this->service->detail($this->service->close($gym, $request->user(), $sessionId, (int) $input['revision'], $status, $input['notes'] ?? null))]);
    }
    public function complete(Request $request, Gym $gym, int $sessionId): JsonResponse { return $this->close($request, $gym, $sessionId, 'completed'); }
    public function abandon(Request $request, Gym $gym, int $sessionId): JsonResponse { return $this->close($request, $gym, $sessionId, 'abandoned'); }

    private function history(Request $request, Gym $gym, int $memberId): JsonResponse
    {
        $input = $request->validate(['status' => ['sometimes', 'in:in_progress,completed,abandoned'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $query = $this->service->query($gym, $memberId)->select(['id', 'schedule_id', 'version_id', 'workout_date', 'timezone', 'status', 'revision', 'started_at', 'ended_at']);
        if (isset($input['status'])) { $query->where('status', $input['status']); }
        $page = $query->orderByDesc('id')->paginate(20);
        return response()->json(['data' => $page->getCollection()->map(fn ($row) => $this->service->summary($row)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => 20]]);
    }
    public function mine(Request $request, Gym $gym): JsonResponse
    {
        return $this->history($request, $gym, $this->service->member($gym, $request->user())->id);
    }
    public function staffHistory(Request $request, Gym $gym, int $memberId): JsonResponse
    {
        $this->schedules->authorize($gym, $request->user(), $memberId); return $this->history($request, $gym, $memberId);
    }
    public function staffShow(Request $request, Gym $gym, int $memberId, int $sessionId): JsonResponse
    {
        $this->schedules->authorize($gym, $request->user(), $memberId);
        return response()->json(['data' => $this->service->detail($this->service->query($gym, $memberId)->findOrFail($sessionId))]);
    }
}
