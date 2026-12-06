<?php

namespace App\Http\Controllers;

use App\Http\Requests\WeeklyScheduleRequest;
use App\Models\Gym;
use App\Services\WeeklyScheduleService;
use Illuminate\Support\Arr;

class WeeklyScheduleController
{
    public function __construct(private WeeklyScheduleService $service) {}
    public function preview(WeeklyScheduleRequest $request, Gym $gym, int $memberId)
    {
        return response()->json(['data' => $this->service->preview($gym, $request->user(), $memberId,
            Arr::only($request->validated(), ['from', 'to', 'version_id', 'pattern', 'notes']))]);
    }
    public function create(WeeklyScheduleRequest $request, Gym $gym, int $memberId)
    {
        return response()->json(['data' => $this->service->create($gym, $request->user(), $memberId,
            Arr::only($request->validated(), ['from', 'to', 'version_id', 'pattern', 'notes']))], 201);
    }
}
