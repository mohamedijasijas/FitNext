<?php

namespace App\Http\Controllers;

use App\Http\Resources\GymExerciseResource;
use App\Models\Gym;
use App\Models\GymExerciseAlternative;
use App\Models\GymExerciseRestriction;
use App\Services\GymAlternativeService;
use App\Services\GymAssetsAccess;
use Illuminate\Http\Request;

class GymAlternativeController
{
    public function __construct(private GymAssetsAccess $access, private GymAlternativeService $alternatives) {}

    private function result(GymExerciseAlternative $item): array
    {
        return ['id' => $item->id, 'exercise_id' => $item->exercise_id, 'alternative_id' => $item->alternative_id,
            'priority' => $item->priority, 'notes' => $item->notes, 'approved_by' => $item->approved_by,
            'approved_at' => $item->approved_at?->toIso8601String(), 'exercise' => new GymExerciseResource($item->alternative)];
    }

    public function index(Request $request, Gym $gym, int $exerciseId)
    {
        $data = $request->validate(['member_id' => ['sometimes', 'integer', 'min:1'], 'available_only' => ['sometimes', 'boolean']]);
        $actor = $this->access->actor($gym, $request->user());
        $source = $this->access->target($gym, 'exercise', $exerciseId, $actor);
        $excluded = [];
        if (isset($data['member_id'])) {
            $this->access->member($gym, (int) $data['member_id'], $actor);
            $excluded = GymExerciseRestriction::where('gym_id', $gym->id)->where('member_id', $data['member_id'])->pluck('exercise_id')->all();
        }
        $query = GymExerciseAlternative::with('alternative.equipment')->where('gym_id', $gym->id)->where('exercise_id', $exerciseId)
            ->whereHas('alternative', fn ($q) => $q->where('gym_id', $gym->id)->where('status', 'active'));
        if ($source->status !== 'active') { $query->whereRaw('1 = 0'); }
        if ($excluded !== []) { $query->whereNotIn('alternative_id', $excluded); }
        if ($request->boolean('available_only')) {
            $query->whereHas('alternative', fn ($q) => $q->whereDoesntHave('equipment', fn ($e) => $e->where('status', '!=', 'available')));
        }

        return response()->json(['data' => $query->orderBy('priority')->orderBy('id')->get()->map(fn ($item) => $this->result($item)),
            'meta' => ['member_id' => isset($data['member_id']) ? (int) $data['member_id'] : null,
                'source_restricted' => in_array($exerciseId, $excluded, true), 'source_archived' => $source->status === 'archived']]);
    }

    public function approve(Request $request, Gym $gym, int $exerciseId, int $alternativeId)
    {
        $data = $request->validate(['priority' => ['sometimes', 'integer', 'min:1', 'max:100'], 'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'gym_id' => ['prohibited'], 'approved_by' => ['prohibited'], 'approved_at' => ['prohibited'], 'exercise_id' => ['prohibited'], 'alternative_id' => ['prohibited']]);
        $item = $this->alternatives->approve($gym, $request->user(), $exerciseId, $alternativeId, $data);

        return response()->json(['data' => $this->result($item)]);
    }

    public function destroy(Request $request, Gym $gym, int $exerciseId, int $alternativeId)
    {
        $this->alternatives->remove($gym, $request->user(), $exerciseId, $alternativeId);

        return response()->noContent();
    }

    public function restrictions(Request $request, Gym $gym, int $memberId)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $actor = $this->access->actor($gym, $request->user());
        $this->access->member($gym, $memberId, $actor);
        $page = GymExerciseRestriction::with('exercise.equipment')->where('gym_id', $gym->id)->where('member_id', $memberId)->orderByDesc('id')->paginate(20);
        $page->through(fn ($item) => ['id' => $item->id, 'member_id' => $item->member_id, 'exercise_id' => $item->exercise_id,
            'reason' => $item->reason, 'recorded_by' => $item->created_by, 'exercise' => new GymExerciseResource($item->exercise)]);

        return response()->json($page);
    }

    public function restrict(Request $request, Gym $gym, int $memberId, int $exerciseId)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $item = $this->alternatives->restrict($gym, $request->user(), $memberId, $exerciseId, $data['reason']);

        return response()->json(['data' => ['id' => $item->id, 'member_id' => $item->member_id, 'exercise_id' => $item->exercise_id, 'reason' => $item->reason]]);
    }

    public function unrestrict(Request $request, Gym $gym, int $memberId, int $exerciseId)
    {
        $this->alternatives->unrestrict($gym, $request->user(), $memberId, $exerciseId);

        return response()->noContent();
    }
}
