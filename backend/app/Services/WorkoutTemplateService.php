<?php

namespace App\Services;

use App\Http\Resources\GymExerciseResource;
use App\Models\Gym;
use App\Models\GymExercise;
use App\Models\GymMedia;
use App\Models\GymMembership;
use App\Models\User;
use App\Models\WorkoutTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutTemplateService
{
    public const RELATIONS = ['days.entries.sets', 'days.entries.exercise.equipment'];

    public function __construct(private GymAssetsAccess $access) {}

    public function visibleQuery(Gym $gym, User $user, GymMembership $actor)
    {
        $query = WorkoutTemplate::where('gym_id', $gym->id);
        if (! $actor->hasAnyRole(['owner', 'admin'])) {
            $query->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('status', 'published'));
        }

        return $query;
    }

    public function find(Gym $gym, User $user, GymMembership $actor, int $id): WorkoutTemplate
    {
        return $this->visibleQuery($gym, $user, $actor)->findOrFail($id);
    }

    public function detail(WorkoutTemplate $template): WorkoutTemplate
    {
        return $template->load(self::RELATIONS);
    }

    private function editor(WorkoutTemplate $template, User $user, GymMembership $actor): void
    {
        abort_unless($actor->hasAnyRole(['owner', 'admin']) || (int) $template->created_by === $user->id, 403);
    }

    private function draft(WorkoutTemplate $template, int $revision): void
    {
        abort_unless($template->status === 'draft', 409, 'Only draft templates can be edited. Duplicate this template to make changes.');
        $this->revision($template, $revision);
    }

    private function revision(WorkoutTemplate $template, int $revision): void
    {
        abort_unless($template->revision === $revision, 409, 'Template changed. Reload it before saving.');
    }

    private function changed(WorkoutTemplate $template, User $user): void
    {
        $template->forceFill(['revision' => $template->revision + 1, 'updated_by' => $user->id])->save();
    }

    public function create(Gym $gym, User $user, array $data): WorkoutTemplate
    {
        return DB::transaction(function () use ($gym, $user, $data): WorkoutTemplate {
            $this->access->actor($gym, $user, true);

            return $this->detail(WorkoutTemplate::create($data + ['gym_id' => $gym->id, 'created_by' => $user->id,
                'updated_by' => $user->id, 'status' => 'draft', 'revision' => 1, 'difficulty' => 'beginner'])->refresh());
        }, 3);
    }

    public function update(Gym $gym, User $user, int $id, int $revision, array $data): WorkoutTemplate
    {
        return DB::transaction(function () use ($gym, $user, $id, $revision, $data): WorkoutTemplate {
            $actor = $this->access->actor($gym, $user, true);
            $template = $this->find($gym, $user, $actor, $id);
            $this->editor($template, $user, $actor);
            $this->draft($template, $revision);
            if ($data === []) { $this->invalid('name', 'Provide at least one header field to update.'); }
            $template->fill($data);
            $this->changed($template, $user);

            return $this->detail($template);
        }, 3);
    }

    public function replace(Gym $gym, User $user, int $id, int $revision, array $days): WorkoutTemplate
    {
        return DB::transaction(function () use ($gym, $user, $id, $revision, $days): WorkoutTemplate {
            $actor = $this->access->actor($gym, $user, true);
            $template = $this->find($gym, $user, $actor, $id);
            $this->editor($template, $user, $actor);
            $this->draft($template, $revision);
            $this->validateTree($gym, $days, false);
            $template->days()->delete();
            $this->writeTree($template, $days);
            $this->changed($template, $user);

            return $this->detail($template);
        }, 3);
    }

    public function publish(Gym $gym, User $user, int $id, int $revision): WorkoutTemplate
    {
        return DB::transaction(function () use ($gym, $user, $id, $revision): WorkoutTemplate {
            $actor = $this->access->actor($gym, $user, true);
            $template = $this->find($gym, $user, $actor, $id);
            $this->editor($template, $user, $actor);
            if ($template->status === 'published') { return $this->detail($template); }
            $this->draft($template, $revision);
            $template->load(self::RELATIONS);
            $this->validateTree($gym, $this->tree($template), true);
            foreach ($template->days as $day) {
                foreach ($day->entries as $entry) {
                    $snapshot = (new GymExerciseResource($entry->exercise))->resolve(Request::create('/'));
                    // Flatten nested resources before Eloquent JSON casting.
                    $snapshot = json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
                    $snapshot['media_ids'] = GymMedia::where('gym_id', $gym->id)->where('target_type', 'exercise')->where('target_id', $entry->exercise_id)->orderBy('id')->pluck('id')->all();
                    $entry->update(['exercise_snapshot' => $snapshot]);
                }
            }
            $template->status = 'published';
            $template->published_at = now();
            $this->changed($template, $user);

            return $this->detail($template);
        }, 3);
    }

    public function duplicate(Gym $gym, User $user, int $id, ?string $name): WorkoutTemplate
    {
        return DB::transaction(function () use ($gym, $user, $id, $name): WorkoutTemplate {
            $actor = $this->access->actor($gym, $user, true);
            $source = $this->detail($this->find($gym, $user, $actor, $id));
            $days = $this->tree($source);
            $this->validateTree($gym, $days, false);
            $copy = WorkoutTemplate::create([
                'gym_id' => $gym->id, 'name' => $name ?? mb_substr('Copy of '.$source->name, 0, 150),
                'description' => $source->description, 'goal' => $source->goal, 'difficulty' => $source->difficulty,
                'status' => 'draft', 'revision' => 1, 'created_by' => $user->id, 'updated_by' => $user->id,
            ]);
            $this->writeTree($copy, $days);

            return $this->detail($copy);
        }, 3);
    }

    public function archive(Gym $gym, User $user, int $id, int $revision): WorkoutTemplate
    {
        return DB::transaction(function () use ($gym, $user, $id, $revision): WorkoutTemplate {
            $actor = $this->access->actor($gym, $user, true);
            $template = $this->find($gym, $user, $actor, $id);
            $this->editor($template, $user, $actor);
            if ($template->status !== 'archived') {
                $this->revision($template, $revision);
                $template->status = 'archived';
                $this->changed($template, $user);
            }

            return $this->detail($template);
        }, 3);
    }

    private function writeTree(WorkoutTemplate $template, array $days): void
    {
        foreach ($days as $i => $day) {
            $row = $template->days()->create(['position' => $i + 1, 'name' => $day['name'], 'is_rest_day' => $day['is_rest_day'] ?? false, 'notes' => $day['notes'] ?? null]);
            foreach ($day['exercises'] as $j => $entry) {
                $exercise = $row->entries()->create(['position' => $j + 1, 'exercise_id' => $entry['exercise_id'], 'notes' => $entry['notes'] ?? null, 'superset_key' => $entry['superset_key'] ?? null]);
                foreach ($entry['sets'] as $k => $set) { $exercise->sets()->create($set + ['position' => $k + 1, 'set_type' => 'working']); }
            }
        }
    }

    private function tree(WorkoutTemplate $template): array
    {
        return $template->days->map(fn ($day) => ['name' => $day->name, 'is_rest_day' => $day->is_rest_day, 'notes' => $day->notes,
            'exercises' => $day->entries->map(fn ($entry) => ['exercise_id' => $entry->exercise_id, 'notes' => $entry->notes,
                'superset_key' => $entry->superset_key, 'sets' => $entry->sets->map(fn ($set) => $set->only([
                    'set_type', 'target_type', 'reps_min', 'reps_max', 'duration_seconds', 'weight', 'weight_unit', 'weight_mode', 'weight_note', 'rest_seconds'
                ]))->all()])->all()])->all();
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    private function validateTree(Gym $gym, array $days, bool $publish): void
    {
        $ids = [];
        $entries = 0;
        $sets = 0;
        $trainingDays = 0;
        foreach ($days as $i => $day) {
            $rest = (bool) ($day['is_rest_day'] ?? false);
            if ($rest && $day['exercises'] !== []) { $this->invalid("days.{$i}.exercises", 'Rest days cannot contain exercises.'); }
            if (! $rest) {
                $trainingDays++;
                if ($publish && $day['exercises'] === []) { $this->invalid("days.{$i}.exercises", 'A training day needs at least one exercise before publication.'); }
            }
            foreach ($day['exercises'] as $j => $entry) {
                $ids[] = (int) $entry['exercise_id'];
                $entries++;
                foreach ($entry['sets'] as $k => $set) {
                    $sets++;
                    $field = "days.{$i}.exercises.{$j}.sets.{$k}";
                    $min = $set['reps_min'] ?? null; $max = $set['reps_max'] ?? null;
                    $duration = $set['duration_seconds'] ?? null;
                    if ($set['target_type'] === 'reps' && ($min === null || $max === null || $min > $max || $duration !== null)) {
                        $this->invalid($field, 'Rep targets need reps_min <= reps_max and no duration.');
                    }
                    if ($set['target_type'] === 'time' && ($duration === null || $min !== null || $max !== null)) {
                        $this->invalid($field, 'Timed targets need duration_seconds and no rep fields.');
                    }
                    $weight = $set['weight'] ?? null; $unit = $set['weight_unit'] ?? null; $mode = $set['weight_mode'] ?? null;
                    if ($weight !== null && ($unit === null || ! in_array($mode, ['total', 'per_hand', 'assistance'], true))) {
                        $this->invalid($field.'.weight', 'A numeric weight needs kg/lb and total/per_hand/assistance mode.');
                    }
                    if ($weight === null && ($unit !== null || ($mode !== null && $mode !== 'bodyweight'))) {
                        $this->invalid($field.'.weight', 'Without a numeric weight, omit its unit and use bodyweight or no mode.');
                    }
                }
            }
            if ($publish) { $this->supersets($day['exercises'], $i); }
        }
        if ($entries > 100 || $sets > 500) { $this->invalid('days', 'A template supports at most 100 exercise entries and 500 sets.'); }
        if ($publish && $trainingDays === 0) { $this->invalid('days', 'At least one training day is required.'); }
        $ids = array_values(array_unique($ids));
        $exercises = GymExercise::with('equipment')->where('gym_id', $gym->id)->whereIn('id', $ids)->get();
        if ($exercises->count() !== count($ids) || $exercises->contains(fn ($exercise) => $exercise->status !== 'active')) {
            $this->invalid('days', 'Choose active exercises from this gym only.');
        }
        if ($publish && $exercises->contains(fn ($exercise) => $exercise->equipment->contains(fn ($item) => $item->status === 'archived'))) {
            $this->invalid('days', 'Resolve archived equipment links before publishing.');
        }
    }

    private function supersets(array $entries, int $day): void
    {
        $groups = [];
        foreach ($entries as $index => $entry) {
            if (($entry['superset_key'] ?? null) !== null) { $groups[$entry['superset_key']][] = $index; }
        }
        foreach ($groups as $indices) {
            $count = count($indices);
            if ($count < 2 || $count > 4 || max($indices) - min($indices) + 1 !== $count) {
                $this->invalid("days.{$day}.exercises", 'A superset must contain 2–4 contiguous exercise entries.');
            }
            $setCount = count($entries[$indices[0]]['sets']);
            foreach ($indices as $index) {
                if (count($entries[$index]['sets']) !== $setCount) { $this->invalid("days.{$day}.exercises", 'Superset entries must have equal set counts.'); }
                if ($index !== max($indices)) {
                    foreach ($entries[$index]['sets'] as $set) {
                        if ((int) $set['rest_seconds'] !== 0) { $this->invalid("days.{$day}.exercises", 'Only the final exercise in a superset may prescribe rest after each round.'); }
                    }
                }
            }
        }
    }
}
