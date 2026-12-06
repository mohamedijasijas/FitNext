<?php

namespace App\Http\Controllers;

use App\Http\Resources\GymPersonResource;
use App\Models\Gym;
use App\Models\GymPerson;
use App\Services\GymPeopleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class GymPeopleController
{
    private const RELATIONS = ['user', 'profile', 'trainerLink.trainer.user', 'trainerLink.trainer.profile'];

    public function __construct(private GymPeopleService $people) {}

    private function manager(Request $request): bool
    {
        return $request->attributes->get('gym_membership')->hasAnyRole(['owner', 'admin']);
    }

    private function allowRead(Request $request, string $role): void
    {
        $actor = $request->attributes->get('gym_membership');
        abort_unless($this->manager($request) || ($role === 'member' && $actor->hasAnyRole(['trainer'])), 403);
    }

    private function readPerson(Request $request, Gym $gym, int $id, string $role): GymPerson
    {
        $this->allowRead($request, $role);
        $person = $this->people->person($gym, $id, $role);
        if (! $this->manager($request)) {
            $actor = $request->attributes->get('gym_membership');
            abort_unless($person->status === 'active' && $person->user->is_active &&
                $person->trainerLink()->where('gym_id', $gym->id)->where('trainer_id', $actor->id)->exists(), 404);
        }

        return $person;
    }

    public function index(Request $request, Gym $gym, string $people_role)
    {
        $this->allowRead($request, $people_role);
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'trainer_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = GymPerson::with(self::RELATIONS)->where('gym_id', $gym->id)->whereJsonContains('roles', $people_role);
        if (! $this->manager($request)) {
            $actor = $request->attributes->get('gym_membership');
            $query->where('status', 'active')->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->whereHas('trainerLink', fn ($q) => $q->where('gym_id', $gym->id)->where('trainer_id', $actor->id));
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['trainer_id'])) {
            $query->whereHas('trainerLink', fn ($q) => $q->where('gym_id', $gym->id)->where('trainer_id', $filters['trainer_id']));
        }
        if (isset($filters['search']) && trim($filters['search']) !== '') {
            $term = '%'.trim($filters['search']).'%';
            $query->where(function ($q) use ($term): void {
                $q->whereHas('profile', fn ($p) => $p->where('display_name', 'like', $term)->orWhere('phone', 'like', $term))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }

        return GymPersonResource::collection($query->orderByDesc('id')->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function show(Request $request, Gym $gym, int $personId, string $people_role)
    {
        return new GymPersonResource($this->readPerson($request, $gym, $personId, $people_role)->load(self::RELATIONS));
    }

    public function store(Request $request, Gym $gym, string $people_role)
    {
        abort_unless($this->manager($request), 403);
        $this->normalise($request);
        $existing = $request->has('existing_membership_id');
        $rules = $existing ? [
            'existing_membership_id' => ['required', 'integer', 'min:1'],
            'name' => ['prohibited'], 'email' => ['prohibited'], 'password' => ['prohibited'],
            'password_confirmation' => ['prohibited'], 'phone' => ['prohibited'], 'staff_notes' => ['prohibited'],
        ] : [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()],
            'phone' => ['nullable', 'string', 'max:30'],
            'staff_notes' => ['nullable', 'string', 'max:5000'],
        ];
        $data = $request->validate($rules + $this->protectedFields());
        $person = $this->people->create($gym, $request->user(), $people_role, $data);

        return (new GymPersonResource($person->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Gym $gym, int $personId, string $people_role)
    {
        abort_unless($this->manager($request), 403);
        $this->normalise($request);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'staff_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'email' => ['prohibited'], 'password' => ['prohibited'], 'existing_membership_id' => ['prohibited'],
        ] + $this->protectedFields());
        $person = $this->people->update($gym, $request->user(), $personId, $people_role, $data);

        return new GymPersonResource($person->load(self::RELATIONS));
    }

    public function status(Request $request, Gym $gym, int $personId, string $people_role)
    {
        abort_unless($this->manager($request), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $person = $this->people->status($gym, $request->user(), $personId, $people_role, $data['status']);

        return new GymPersonResource($person->load(self::RELATIONS));
    }

    public function assign(Request $request, Gym $gym, int $personId)
    {
        abort_unless($this->manager($request), 403);
        $data = $request->validate(['trainer_id' => ['present', 'nullable', 'integer', 'min:1']]);
        $person = $this->people->setTrainer($gym, $request->user(), $personId, isset($data['trainer_id']) ? (int) $data['trainer_id'] : null);

        return new GymPersonResource($person->load(self::RELATIONS));
    }

    public function history(Request $request, Gym $gym, int $personId)
    {
        abort_unless($this->manager($request), 403);
        $this->people->person($gym, $personId, 'member');
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json(DB::table('trainer_assignment_events')->where('gym_id', $gym->id)->where('member_id', $personId)->orderByDesc('id')->paginate(20));
    }

    private function protectedFields(): array
    {
        return array_fill_keys(['gym_id', 'user_id', 'roles', 'is_active', 'auth_version', 'status'], ['prohibited']);
    }

    private function normalise(Request $request): void
    {
        foreach (['name', 'email', 'phone'] as $field) {
            if ($request->has($field) && is_string($request->input($field))) {
                $value = trim($request->input($field));
                $request->merge([$field => $field === 'email' ? strtolower($value) : $value]);
            }
        }
    }
}
