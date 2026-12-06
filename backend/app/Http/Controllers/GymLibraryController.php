<?php

namespace App\Http\Controllers;

use App\Http\Requests\GymEquipmentRequest;
use App\Http\Requests\GymExerciseRequest;
use App\Http\Resources\GymEquipmentResource;
use App\Http\Resources\GymExerciseResource;
use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Services\GymLibraryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GymLibraryController
{
    public function __construct(private GymLibraryService $library) {}

    private function manager(Request $request): bool
    {
        return $request->attributes->get('gym_membership')->hasAnyRole(['owner', 'admin']);
    }

    private function filters(Request $request, array $extra): array
    {
        return $request->validate($extra + [
            'search' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    public function options(Request $request, Gym $gym)
    {
        $labels = fn ($values) => array_map(fn ($key) => ['id' => $key, 'name' => ucwords(str_replace('_', ' ', $key))], $values);

        return response()->json(['data' => [
            'muscle_groups' => $labels(GymLibraryService::MUSCLES),
            'exercise_types' => $labels(GymLibraryService::TYPES),
            'difficulties' => $labels(GymLibraryService::DIFFICULTIES),
            'equipment_statuses' => $labels(GymLibraryService::EQUIPMENT_STATUSES),
            'exercise_statuses' => $labels(['active', 'archived']),
            'permissions' => [
                'manage_equipment' => $this->manager($request),
                'edit_exercises' => true,
                'archive_exercises' => $this->manager($request),
            ],
        ]]);
    }

    public function equipmentIndex(Request $request, Gym $gym)
    {
        $data = $this->filters($request, ['status' => ['sometimes', Rule::in(GymLibraryService::EQUIPMENT_STATUSES)]]);
        abort_if(($data['status'] ?? '') === 'archived' && ! $this->manager($request), 403);
        $query = GymEquipment::where('gym_id', $gym->id);
        if (isset($data['status'])) { $query->where('status', $data['status']); }
        else { $query->where('status', '!=', 'archived'); }
        if (isset($data['search']) && trim($data['search']) !== '') {
            $search = '%'.trim($data['search']).'%';
            $query->where(fn ($q) => $q->where('name', 'like', $search)->orWhere('code', 'like', $search)->orWhere('location', 'like', $search));
        }

        return GymEquipmentResource::collection($query->orderBy('name')->orderBy('id')->paginate($data['per_page'] ?? 20)->withQueryString());
    }

    public function equipmentShow(Request $request, Gym $gym, int $equipmentId)
    {
        $item = $this->library->equipment($gym, $equipmentId);
        abort_if($item->status === 'archived' && ! $this->manager($request), 404);

        return new GymEquipmentResource($item);
    }

    public function equipmentStore(GymEquipmentRequest $request, Gym $gym)
    {
        return (new GymEquipmentResource($this->library->saveEquipment($gym, $request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function equipmentUpdate(GymEquipmentRequest $request, Gym $gym, int $equipmentId)
    {
        return new GymEquipmentResource($this->library->saveEquipment($gym, $request->user(), $request->validated(), $equipmentId));
    }

    public function equipmentStatus(Request $request, Gym $gym, int $equipmentId)
    {
        $data = $request->validate(['status' => ['required', Rule::in(GymLibraryService::EQUIPMENT_STATUSES)]]);

        return new GymEquipmentResource($this->library->equipmentStatus($gym, $request->user(), $equipmentId, $data['status']));
    }

    public function exerciseIndex(Request $request, Gym $gym)
    {
        $data = $this->filters($request, [
            'status' => ['sometimes', Rule::in(['active', 'archived'])],
            'muscle' => ['sometimes', Rule::in(GymLibraryService::MUSCLES)],
            'exercise_type' => ['sometimes', Rule::in(GymLibraryService::TYPES)],
            'difficulty' => ['sometimes', Rule::in(GymLibraryService::DIFFICULTIES)],
            'equipment_id' => ['sometimes', 'integer', 'min:1'],
            'bodyweight_only' => ['sometimes', 'boolean'],
        ]);
        abort_if(($data['status'] ?? '') === 'archived' && ! $this->manager($request), 403);
        $query = GymExercise::with('equipment')->where('gym_id', $gym->id)->where('status', $data['status'] ?? 'active');
        if (isset($data['muscle'])) {
            $query->where(fn ($q) => $q->where('primary_muscle', $data['muscle'])->orWhereJsonContains('secondary_muscles', $data['muscle']));
        }
        foreach (['exercise_type', 'difficulty'] as $field) {
            if (isset($data[$field])) { $query->where($field, $data[$field]); }
        }
        if (isset($data['equipment_id'])) {
            $this->library->equipment($gym, (int) $data['equipment_id']);
            $query->whereHas('equipment', fn ($q) => $q->where('gym_equipment.id', $data['equipment_id']));
        }
        if ($request->boolean('bodyweight_only')) { $query->whereDoesntHave('equipment'); }
        if (isset($data['search']) && trim($data['search']) !== '') {
            $query->where('name_key', 'like', '%'.mb_strtolower(trim($data['search'])).'%');
        }

        return GymExerciseResource::collection($query->orderBy('name')->orderBy('id')->paginate($data['per_page'] ?? 20)->withQueryString());
    }

    public function exerciseShow(Request $request, Gym $gym, int $exerciseId)
    {
        $item = $this->library->exercise($gym, $exerciseId);
        abort_if($item->status === 'archived' && ! $this->manager($request), 404);

        return new GymExerciseResource($item->load('equipment'));
    }

    public function exerciseStore(GymExerciseRequest $request, Gym $gym)
    {
        return (new GymExerciseResource($this->library->saveExercise($gym, $request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function exerciseUpdate(GymExerciseRequest $request, Gym $gym, int $exerciseId)
    {
        return new GymExerciseResource($this->library->saveExercise($gym, $request->user(), $request->validated(), $exerciseId));
    }

    public function exerciseStatus(Request $request, Gym $gym, int $exerciseId)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);

        return new GymExerciseResource($this->library->exerciseStatus($gym, $request->user(), $exerciseId, $data['status']));
    }
}
