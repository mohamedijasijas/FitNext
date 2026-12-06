<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Services\WorkoutFeedbackService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class WorkoutFeedbackController
{
    public function __construct(private WorkoutFeedbackService $service) {}

    public function mine(Request $request, Gym $gym, int $sessionId)
    {
        $feedback = $this->service->mine($gym, $request->user(), $sessionId);
        return response()->json(['data' => $feedback ? $this->service->data($feedback) : null]);
    }
    public function save(Request $request, Gym $gym, int $sessionId)
    {
        $input = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'difficulty' => ['required', 'in:easy,about_right,hard'],
            'effort' => ['required', 'integer', 'min:1', 'max:10'], 'needs_help' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:3000']]);
        return response()->json(['data' => $this->service->data($this->service->save($gym, $request->user(), $sessionId,
            Arr::only($input, ['revision', 'difficulty', 'effort', 'needs_help', 'comment'])))]);
    }
    public function staffShow(Request $request, Gym $gym, int $memberId, int $sessionId)
    {
        $feedback = $this->service->staffShow($gym, $request->user(), $memberId, $sessionId);
        return response()->json(['data' => $feedback ? $this->service->data($feedback) : null]);
    }
    public function review(Request $request, Gym $gym, int $memberId, int $sessionId)
    {
        $input = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'reply' => ['required', 'string', 'max:3000']]);
        return response()->json(['data' => $this->service->data($this->service->review($gym, $request->user(), $memberId, $sessionId, (int) $input['revision'], $input['reply']))]);
    }
    public function queue(Request $request, Gym $gym)
    {
        $input = $request->validate(['status' => ['sometimes', 'in:pending,reviewed'], 'needs_help' => ['sometimes', 'boolean'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $page = $this->service->queue($gym, $request->user(), $input);
        return response()->json(['data' => $page->getCollection()->map(fn ($item) => $this->service->data($item, false)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => 20]]);
    }
}
