<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGymRequest;
use App\Http\Requests\UpdateGymRequest;
use App\Http\Resources\GymResource;
use App\Models\Gym;
use App\Services\GymOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GymController
{
    public function index(Request $request)
    {
        $gyms = Gym::where('status', 'active')->whereHas('memberships', fn ($query) => $query->where('user_id', $request->user()->id)->where('status', 'active'))->orderBy('name')->paginate(20);

        return GymResource::collection($gyms);
    }

    public function store(StoreGymRequest $request, GymOnboardingService $onboarding): JsonResponse
    {
        $gym = $onboarding->create($request->user(), $request->validated());
        $gym->refresh();

        return response()->json(['message' => 'Gym created. You are the owner.', 'data' => new GymResource($gym)], 201);
    }

    public function show(Gym $gym): GymResource
    {
        return new GymResource($gym);
    }

    public function update(UpdateGymRequest $request, Gym $gym): JsonResponse
    {
        $gym->update($request->validated());

        return response()->json(['message' => 'Gym updated.', 'data' => new GymResource($gym)]);
    }

    public function context(Request $request, Gym $gym): JsonResponse
    {
        $membership = $request->attributes->get('gym_membership');

        return response()->json(['message' => 'Gym context loaded.', 'data' => ['gym' => new GymResource($gym), 'membership_id' => $membership->id, 'roles' => $membership->roles, 'permissions' => $membership->permissions()]]);
    }
}
