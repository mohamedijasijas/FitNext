<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkoutTemplateStructureRequest;
use App\Http\Resources\WorkoutTemplateResource;
use App\Models\Gym;
use App\Services\GymAssetsAccess;
use App\Services\WorkoutTemplateService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Arr;

class WorkoutTemplateController
{
    public function __construct(private WorkoutTemplateService $templates, private GymAssetsAccess $access) {}

    private function headerRules(bool $create): array
    {
        return [
            'name' => [$create ? 'required' : 'sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'goal' => ['sometimes', 'nullable', 'string', 'max:200'],
            'difficulty' => ['sometimes', Rule::in(['beginner', 'intermediate', 'advanced'])],
        ] + array_fill_keys(['id', 'gym_id', 'created_by', 'updated_by', 'status', 'published_at', 'days'], ['prohibited']);
    }

    private function normalise(Request $request): void
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => preg_replace('/\s+/u', ' ', trim($request->input('name')))]);
        }
    }

    public function index(Request $request, Gym $gym)
    {
        $data = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
            'difficulty' => ['sometimes', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $actor = $this->access->actor($gym, $request->user());
        $query = $this->templates->visibleQuery($gym, $request->user(), $actor)->withCount('days');
        if (isset($data['status'])) { $query->where('status', $data['status']); }
        else { $query->where('status', '!=', 'archived'); }
        if (isset($data['difficulty'])) { $query->where('difficulty', $data['difficulty']); }
        if (isset($data['search']) && trim($data['search']) !== '') { $query->where('name', 'like', '%'.trim($data['search']).'%'); }

        return WorkoutTemplateResource::collection($query->orderByDesc('id')->paginate($data['per_page'] ?? 20)->withQueryString());
    }

    public function store(Request $request, Gym $gym)
    {
        $this->normalise($request);
        $validated = $request->validate($this->headerRules(true) + ['revision' => ['prohibited']]);
        $data = Arr::only($validated, ['name', 'description', 'goal', 'difficulty']);

        return (new WorkoutTemplateResource($this->templates->create($gym, $request->user(), $data)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Gym $gym, int $templateId)
    {
        $actor = $this->access->actor($gym, $request->user());

        return new WorkoutTemplateResource($this->templates->detail($this->templates->find($gym, $request->user(), $actor, $templateId)));
    }

    public function update(Request $request, Gym $gym, int $templateId)
    {
        $this->normalise($request);
        $data = $request->validate($this->headerRules(false) + ['revision' => ['required', 'integer', 'min:1']]);
        $revision = (int) $data['revision'];
        $data = Arr::only($data, ['name', 'description', 'goal', 'difficulty']);

        return new WorkoutTemplateResource($this->templates->update($gym, $request->user(), $templateId, $revision, $data));
    }

    public function structure(WorkoutTemplateStructureRequest $request, Gym $gym, int $templateId)
    {
        $data = $request->validated();

        return new WorkoutTemplateResource($this->templates->replace($gym, $request->user(), $templateId, (int) $data['revision'], $data['days']));
    }

    public function publish(Request $request, Gym $gym, int $templateId)
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);

        return new WorkoutTemplateResource($this->templates->publish($gym, $request->user(), $templateId, (int) $data['revision']));
    }

    public function duplicate(Request $request, Gym $gym, int $templateId)
    {
        $this->normalise($request);
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:150']]);

        return (new WorkoutTemplateResource($this->templates->duplicate($gym, $request->user(), $templateId, $data['name'] ?? null)))->response()->setStatusCode(201);
    }

    public function archive(Request $request, Gym $gym, int $templateId)
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);

        return new WorkoutTemplateResource($this->templates->archive($gym, $request->user(), $templateId, (int) $data['revision']));
    }
}
