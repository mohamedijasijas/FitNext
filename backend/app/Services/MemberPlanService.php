<?php

namespace App\Services;

use App\Http\Resources\GymExerciseResource;
use App\Models\Gym;
use App\Models\GymEquipment;
use App\Models\GymExercise;
use App\Models\GymExerciseRestriction;
use App\Models\GymMedia;
use App\Models\MemberPlan;
use App\Models\MemberPlanActivation;
use App\Models\MemberPlanVersion;
use App\Models\User;
use App\Models\WorkoutTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MemberPlanService
{
    public function __construct(private GymAssetsAccess $access, private MemberPlanStructureValidator $validator) {}

    public function authorizedPlan(Gym $gym, User $user, int $memberId, bool $lock = false): ?MemberPlan
    {
        $actor = $this->access->actor($gym, $user, $lock);
        $this->access->member($gym, $memberId, $actor);

        return MemberPlan::where('gym_id', $gym->id)->where('member_id', $memberId)->first();
    }

    public function version(MemberPlan $plan, int $id): MemberPlanVersion
    {
        return $plan->versions()->findOrFail($id);
    }

    public function activeId(MemberPlan $plan): ?int
    {
        $id = MemberPlanActivation::where('plan_id', $plan->id)->value('version_id');

        return $id === null ? null : (int) $id;
    }

    public function current(Gym $gym, int $memberId): ?MemberPlanVersion
    {
        $plan = MemberPlan::where('gym_id', $gym->id)->where('member_id', $memberId)->first();
        if (! $plan || ($id = $this->activeId($plan)) === null) { return null; }

        return $plan->versions()->where('status', 'published')->find($id);
    }

    private function revision(MemberPlan $plan, int $revision): void
    {
        abort_unless($plan->revision === $revision, 409, 'Plan changed. Reload the plan revision before saving.');
    }

    private function bump(MemberPlan $plan): void { $plan->revision++; $plan->save(); }

    private function draft(MemberPlanVersion $version): void
    {
        abort_unless($version->status === 'draft', 409, 'Published plan versions are immutable. Create a revision draft.');
    }

    private function newDraft(MemberPlan $plan, User $user, array $document, array $sources, ?int $templateId, ?int $sourceVersion): MemberPlanVersion
    {
        abort_if($plan->versions()->where('status', 'draft')->exists(), 409, 'A draft already exists. Edit or discard it first.');
        $version = $plan->versions()->create(['name' => $document['name'], 'version_no' => $plan->next_version_no, 'status' => 'draft', 'draft_slot' => 1,
            'source_template_id' => $templateId, 'source_version_id' => $sourceVersion,
            'document' => $document, 'sources' => $sources, 'created_by' => $user->id]);
        $plan->next_version_no++;
        $this->bump($plan);

        return $version;
    }

    public function fromTemplate(Gym $gym, User $user, int $memberId, int $revision, int $templateId): MemberPlanVersion
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $revision, $templateId): MemberPlanVersion {
            $plan = $this->authorizedPlan($gym, $user, $memberId, true);
            if (! $plan) {
                abort_unless($revision === 0, 409, 'Use revision 0 for a member without a plan.');
                $plan = MemberPlan::create(['gym_id' => $gym->id, 'member_id' => $memberId, 'revision' => 0, 'next_version_no' => 1]);
            }
            $this->revision($plan, $revision);
            $template = WorkoutTemplate::where('gym_id', $gym->id)->with(WorkoutTemplateService::RELATIONS)->findOrFail($templateId);
            abort_unless($template->status === 'published', 409, 'Select a published template.');
            $sources = [];
            $days = $template->days->map(function ($day) use (&$sources): array {
                return ['name' => $day->name, 'is_rest_day' => $day->is_rest_day, 'notes' => $day->notes,
                    'exercises' => $day->entries->map(function ($entry) use (&$sources): array {
                        $sources[$entry->exercise_id] = $entry->exercise_snapshot;

                        return ['exercise_id' => $entry->exercise_id, 'notes' => $entry->notes, 'superset_key' => $entry->superset_key,
                            'sets' => $entry->sets->map(fn ($set) => $set->only(['set_type', 'target_type', 'reps_min', 'reps_max', 'duration_seconds', 'weight', 'weight_unit', 'weight_mode', 'weight_note', 'rest_seconds']))->all()];
                    })->all()];
            })->all();
            $document = ['name' => $template->name, 'description' => $template->description, 'goal' => $template->goal, 'difficulty' => $template->difficulty, 'days' => $days];

            return $this->newDraft($plan, $user, $this->normalize($document), $sources, $template->id, null);
        }, 3);
    }

    public function update(Gym $gym, User $user, int $memberId, int $versionId, int $revision, array $document): MemberPlanVersion
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $versionId, $revision, $document): MemberPlanVersion {
            $plan = $this->authorizedPlan($gym, $user, $memberId, true); abort_unless($plan, 404);
            $this->revision($plan, $revision); $version = $this->version($plan, $versionId); $this->draft($version);
            $document = $this->normalize($document);
            $this->validator->validate($gym, $document['days'], false);
            $version->update(['document' => $document, 'name' => $document['name']]);
            $this->bump($plan);

            return $version;
        }, 3);
    }

    public function publish(Gym $gym, User $user, int $memberId, int $versionId, int $revision): MemberPlanVersion
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $versionId, $revision): MemberPlanVersion {
            $plan = $this->authorizedPlan($gym, $user, $memberId, true); abort_unless($plan, 404);
            $version = $this->version($plan, $versionId);
            if ($version->status === 'published') { return $version; }
            $this->revision($plan, $revision); $this->draft($version);
            $this->eligible($gym, $memberId, $version);
            $snapshot = $version->document; $sources = [];
            foreach ($snapshot['days'] as $i => &$day) {
                $day['position'] = $i + 1;
                foreach ($day['exercises'] as $j => &$entry) {
                    $id = $entry['exercise_id'];
                    $source = ($version->sources ?? [])[$id] ?? $this->exerciseSnapshot($gym, $id);
                    $entry['position'] = $j + 1; $entry['exercise'] = $source; $sources[$id] = $source;
                    foreach ($entry['sets'] as $k => &$set) { $set['position'] = $k + 1; } unset($set);
                } unset($entry);
            } unset($day);
            $version->update(['snapshot' => $snapshot, 'sources' => $sources, 'status' => 'published', 'draft_slot' => null, 'published_by' => $user->id, 'published_at' => now()]);
            $this->bump($plan);

            return $version;
        }, 3);
    }

    public function activate(Gym $gym, User $user, int $memberId, int $versionId, int $revision): MemberPlan
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $versionId, $revision): MemberPlan {
            $plan = $this->authorizedPlan($gym, $user, $memberId, true); abort_unless($plan, 404);
            $version = $this->version($plan, $versionId);
            abort_unless($version->status === 'published', 409, 'Publish the version before activation.');
            $this->eligible($gym, $memberId, $version);
            if ($this->activeId($plan) === $version->id) { return $plan; }
            $this->revision($plan, $revision);
            MemberPlanActivation::updateOrCreate(['plan_id' => $plan->id], ['version_id' => $version->id]);
            $this->bump($plan);

            return $plan;
        }, 3);
    }

    public function revise(Gym $gym, User $user, int $memberId, int $versionId, int $revision): MemberPlanVersion
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $versionId, $revision): MemberPlanVersion {
            $plan = $this->authorizedPlan($gym, $user, $memberId, true); abort_unless($plan, 404);
            $this->revision($plan, $revision); $source = $this->version($plan, $versionId);
            abort_unless($source->status === 'published', 409, 'Revise a published version.');

            return $this->newDraft($plan, $user, $source->document, $source->sources, $source->source_template_id, $source->id);
        }, 3);
    }

    public function discard(Gym $gym, User $user, int $memberId, int $versionId, int $revision): MemberPlan
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $versionId, $revision): MemberPlan {
            $plan = $this->authorizedPlan($gym, $user, $memberId, true); abort_unless($plan, 404);
            $this->revision($plan, $revision); $version = $this->version($plan, $versionId); $this->draft($version);
            $version->delete(); $this->bump($plan);

            return $plan;
        }, 3);
    }

    public function deactivate(Gym $gym, User $user, int $memberId, int $revision): MemberPlan
    {
        return DB::transaction(function () use ($gym, $user, $memberId, $revision): MemberPlan {
            $plan = $this->authorizedPlan($gym, $user, $memberId, true); abort_unless($plan, 404);
            if ($this->activeId($plan) !== null) {
                $this->revision($plan, $revision); MemberPlanActivation::where('plan_id', $plan->id)->delete(); $this->bump($plan);
            }

            return $plan;
        }, 3);
    }

    public function eligible(Gym $gym, int $memberId, MemberPlanVersion $version): void
    {
        $this->validator->validate($gym, $version->document['days'], true);
        $ids = []; $equipmentIds = [];
        foreach ($version->document['days'] as $day) {
            foreach ($day['exercises'] as $entry) {
                $id = (int) $entry['exercise_id']; $ids[] = $id;
                foreach (($version->sources[$id]['equipment'] ?? []) as $item) { $equipmentIds[] = (int) $item['id']; }
            }
        }
        if (GymExerciseRestriction::where('gym_id', $gym->id)->where('member_id', $memberId)->whereIn('exercise_id', $ids)->exists()) {
            throw ValidationException::withMessages(['days' => ['This plan contains an exercise restricted for this member.']]);
        }
        $equipmentIds = array_values(array_unique($equipmentIds));
        if (GymEquipment::where('gym_id', $gym->id)->where('status', '!=', 'archived')->whereIn('id', $equipmentIds)->count() !== count($equipmentIds)) {
            throw ValidationException::withMessages(['days' => ['Required snapshot equipment is missing or archived.']]);
        }
    }

    private function exerciseSnapshot(Gym $gym, int $id): array
    {
        $exercise = GymExercise::with('equipment')->where('gym_id', $gym->id)->findOrFail($id);
        $data = (new GymExerciseResource($exercise))->resolve(Request::create('/'));
        $data = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $data['media_ids'] = GymMedia::where('gym_id', $gym->id)->where('target_type', 'exercise')->where('target_id', $id)->orderBy('id')->pluck('id')->all();

        return $data;
    }

    private function normalize(array $document): array
    {
        $result = ['name' => trim($document['name']), 'description' => $document['description'] ?? null, 'goal' => $document['goal'] ?? null, 'difficulty' => $document['difficulty'], 'days' => []];
        foreach ($document['days'] as $day) {
            $row = ['name' => $day['name'], 'is_rest_day' => (bool) ($day['is_rest_day'] ?? false), 'notes' => $day['notes'] ?? null, 'exercises' => []];
            foreach ($day['exercises'] as $entry) {
                $item = ['exercise_id' => (int) $entry['exercise_id'], 'notes' => $entry['notes'] ?? null, 'superset_key' => $entry['superset_key'] ?? null, 'sets' => []];
                foreach ($entry['sets'] as $set) {
                    $target = ['set_type' => $set['set_type'] ?? 'working', 'target_type' => $set['target_type'], 'rest_seconds' => (int) $set['rest_seconds']];
                    foreach (['reps_min', 'reps_max', 'duration_seconds'] as $key) { $target[$key] = isset($set[$key]) ? (int) $set[$key] : null; }
                    $target['weight'] = isset($set['weight']) ? number_format((float) $set['weight'], 2, '.', '') : null;
                    foreach (['weight_unit', 'weight_mode', 'weight_note'] as $key) { $target[$key] = $set[$key] ?? null; }
                    $item['sets'][] = $target;
                }
                $row['exercises'][] = $item;
            }
            $result['days'][] = $row;
        }

        return $result;
    }
}
