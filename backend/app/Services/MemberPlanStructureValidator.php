<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymExercise;
use Illuminate\Validation\ValidationException;

// Same prescription/superset contract as the tested Module 05 template builder.
class MemberPlanStructureValidator
{
    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    public function validate(Gym $gym, array $days, bool $publish): void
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
