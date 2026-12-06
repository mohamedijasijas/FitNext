<?php

namespace App\Http\Controllers;

use App\Http\Requests\MemberPlanDocumentRequest;
use App\Http\Resources\MemberPlanVersionResource;
use App\Models\Gym;
use App\Models\GymExercise;
use App\Models\GymExerciseRestriction;
use App\Models\GymMedia;
use App\Models\MemberPlan;
use App\Models\MemberPlanVersion;
use App\Services\GymMediaService;
use App\Services\MemberPlanService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MemberPlanController
{
    public function __construct(private MemberPlanService $plans) {}

    private function plan(Request $request, Gym $gym, int $memberId): MemberPlan
    {
        $plan = $this->plans->authorizedPlan($gym, $request->user(), $memberId); abort_unless($plan, 404);

        return $plan;
    }

    private function revision(Request $request, int $minimum = 1): int
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:'.$minimum]]);

        return (int) $data['revision'];
    }

    private function versionResponse(MemberPlanVersion $version, int $status = 200)
    {
        return (new MemberPlanVersionResource($version))->additional(['meta' => ['plan_revision' => (int) MemberPlan::whereKey($version->plan_id)->value('revision')]])->response()->setStatusCode($status);
    }

    private function planResponse(MemberPlan $plan)
    {
        return response()->json(['data' => ['id' => $plan->id, 'gym_id' => $plan->gym_id, 'member_id' => $plan->member_id,
            'revision' => $plan->revision, 'active_version_id' => $this->plans->activeId($plan),
            'draft_version_id' => $plan->versions()->where('status', 'draft')->value('id')]]);
    }

    public function show(Request $request, Gym $gym, int $memberId)
    {
        return $this->planResponse($this->plan($request, $gym, $memberId));
    }

    public function versions(Request $request, Gym $gym, int $memberId)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $plan = $this->plan($request, $gym, $memberId);
        $page = $plan->versions()->select(['id', 'plan_id', 'version_no', 'name', 'status', 'source_template_id', 'source_version_id', 'created_by', 'published_by', 'published_at', 'created_at'])->paginate(20);

        return MemberPlanVersionResource::collection($page)->additional(['meta' => ['plan_revision' => $plan->revision]]);
    }

    public function create(Request $request, Gym $gym, int $memberId)
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'template_id' => ['required', 'integer', 'min:1']]);

        return $this->versionResponse($this->plans->fromTemplate($gym, $request->user(), $memberId, (int) $data['revision'], (int) $data['template_id']), 201);
    }

    public function versionShow(Request $request, Gym $gym, int $memberId, int $versionId)
    {
        return $this->versionResponse($this->plans->version($this->plan($request, $gym, $memberId), $versionId));
    }

    public function update(MemberPlanDocumentRequest $request, Gym $gym, int $memberId, int $versionId)
    {
        $data = $request->validated();

        return $this->versionResponse($this->plans->update($gym, $request->user(), $memberId, $versionId, (int) $data['revision'], Arr::only($data, ['name', 'description', 'goal', 'difficulty', 'days'])));
    }

    public function publish(Request $request, Gym $gym, int $memberId, int $versionId)
    {
        return $this->versionResponse($this->plans->publish($gym, $request->user(), $memberId, $versionId, $this->revision($request)));
    }

    public function activate(Request $request, Gym $gym, int $memberId, int $versionId)
    {
        return $this->planResponse($this->plans->activate($gym, $request->user(), $memberId, $versionId, $this->revision($request)));
    }

    public function revise(Request $request, Gym $gym, int $memberId, int $versionId)
    {
        return $this->versionResponse($this->plans->revise($gym, $request->user(), $memberId, $versionId, $this->revision($request)), 201);
    }

    public function discard(Request $request, Gym $gym, int $memberId, int $versionId)
    {
        return $this->planResponse($this->plans->discard($gym, $request->user(), $memberId, $versionId, $this->revision($request)));
    }

    public function deactivate(Request $request, Gym $gym, int $memberId)
    {
        return $this->planResponse($this->plans->deactivate($gym, $request->user(), $memberId, $this->revision($request)));
    }

    private function ownMembership(Request $request): int
    {
        $membership = $request->attributes->get('gym_membership');
        abort_unless($membership->hasAnyRole(['member']), 403);

        return $membership->id;
    }

    public function mine(Request $request, Gym $gym)
    {
        $memberId = $this->ownMembership($request);
        $version = $this->plans->current($gym, $memberId);
        if (! $version) { return response()->json(['data' => null]); }
        $review = false;
        try { $this->plans->eligible($gym, $memberId, $version); }
        catch (ValidationException $exception) { $review = true; }

        return response()->json(['data' => ['version_id' => $version->id, 'version_no' => $version->version_no,
            'published_at' => $version->published_at?->toIso8601String(), 'plan' => $version->snapshot, 'requires_review' => $review]]);
    }

    public function media(Request $request, Gym $gym, int $mediaId)
    {
        $memberId = $this->ownMembership($request);
        $version = $this->plans->current($gym, $memberId); abort_unless($version, 404);
        $media = GymMedia::where('gym_id', $gym->id)->where('target_type', 'exercise')->findOrFail($mediaId);
        $allowed = false;
        foreach ($version->snapshot['days'] as $day) {
            foreach ($day['exercises'] as $entry) {
                if ((int) $entry['exercise_id'] === (int) $media->target_id && in_array($mediaId, array_map('intval', $entry['exercise']['media_ids'] ?? []), true)) { $allowed = true; }
            }
        }
        abort_unless($allowed, 404);
        abort_unless(GymExercise::where('gym_id', $gym->id)->whereKey($media->target_id)->where('status', 'active')->exists(), 403);
        abort_if(GymExerciseRestriction::where('gym_id', $gym->id)->where('member_id', $memberId)->where('exercise_id', $media->target_id)->exists(), 403);
        $disk = Storage::disk('local'); abort_unless($disk->exists($media->path), 404);

        return response()->file($disk->path($media->path), [
            'Content-Type' => $media->mime_type,
            'Content-Disposition' => 'inline; filename="media-'.$media->id.'.'.GymMediaService::MIME_EXTENSIONS[$media->mime_type].'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
