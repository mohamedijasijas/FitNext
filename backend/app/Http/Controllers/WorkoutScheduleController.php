<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Services\WorkoutScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class WorkoutScheduleController
{
    public function __construct(private WorkoutScheduleService $service) {}

    private function date(string $date): void
    {
        validator(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->validate();
    }

    private function member(Request $request): int
    {
        $membership = $request->attributes->get('gym_membership');
        abort_unless($membership && $membership->hasAnyRole(['member']), 403);
        return $membership->id;
    }

    private function calendar(Request $request, Gym $gym, int $memberId): JsonResponse
    {
        $input = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d']]);
        $this->service->range($input['from'], $input['to']);
        $rows = $this->service->query($gym, $memberId)->whereBetween('workout_date', [$input['from'], $input['to']])->orderBy('workout_date')->get();
        return response()->json(['data' => $rows->map(fn ($row) => $this->service->summary($row)),
            'meta' => ['timezone' => $gym->timezone, 'today' => $this->service->today($gym), 'from' => $input['from'], 'to' => $input['to']]]);
    }

    public function index(Request $request, Gym $gym, int $memberId): JsonResponse
    {
        $this->service->authorize($gym, $request->user(), $memberId);
        return $this->calendar($request, $gym, $memberId);
    }

    public function save(Request $request, Gym $gym, int $memberId, string $date): JsonResponse
    {
        $this->date($date);
        $input = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'version_id' => ['required', 'integer', 'min:1'],
            'day_position' => ['required', 'integer', 'min:1', 'max:14'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $row = $this->service->save($gym, $request->user(), $memberId, $date, Arr::only($input, ['revision', 'version_id', 'day_position', 'notes']));
        return response()->json(['data' => $this->service->summary($row)]);
    }

    public function cancel(Request $request, Gym $gym, int $memberId, string $date): JsonResponse
    {
        $this->date($date);
        $input = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        return response()->json(['data' => $this->service->summary($this->service->cancel($gym, $request->user(), $memberId, $date, (int) $input['revision']))]);
    }

    public function show(Request $request, Gym $gym, int $memberId, string $date): JsonResponse
    {
        $this->date($date); $this->service->authorize($gym, $request->user(), $memberId);
        return response()->json(['data' => $this->service->workout($gym, $memberId, $date)]);
    }

    public function mine(Request $request, Gym $gym): JsonResponse { return $this->calendar($request, $gym, $this->member($request)); }
    public function today(Request $request, Gym $gym): JsonResponse
    {
        return response()->json(['data' => $this->service->workout($gym, $this->member($request), $this->service->today($gym))]);
    }
    public function myDay(Request $request, Gym $gym, string $date): JsonResponse
    {
        $this->date($date);
        return response()->json(['data' => $this->service->workout($gym, $this->member($request), $date)]);
    }
}
