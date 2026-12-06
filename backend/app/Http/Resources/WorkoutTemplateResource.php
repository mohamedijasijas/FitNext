<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkoutTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id, 'gym_id' => $this->gym_id, 'name' => $this->name,
            'description' => $this->description, 'goal' => $this->goal, 'difficulty' => $this->difficulty,
            'status' => $this->status, 'revision' => $this->revision,
            'created_by' => $this->created_by, 'updated_by' => $this->updated_by,
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
            'day_count' => $this->resource->relationLoaded('days') ? $this->days->count() : (int) $this->days_count,
        ];
        if ($this->resource->relationLoaded('days')) {
            $data['days'] = $this->days->map(fn ($day) => [
                'id' => $day->id, 'position' => $day->position, 'name' => $day->name, 'is_rest_day' => $day->is_rest_day, 'notes' => $day->notes,
                'exercises' => $day->entries->map(fn ($entry) => [
                    'id' => $entry->id, 'position' => $entry->position, 'exercise_id' => $entry->exercise_id,
                    'superset_key' => $entry->superset_key, 'notes' => $entry->notes,
                    'uses_snapshot' => $entry->exercise_snapshot !== null,
                    'source_status' => $entry->exercise->status,
                    'exercise' => $entry->exercise_snapshot ?? (new GymExerciseResource($entry->exercise))->resolve($request),
                    'sets' => $entry->sets->map(fn ($set) => $set->only([
                        'id', 'position', 'set_type', 'target_type', 'reps_min', 'reps_max', 'duration_seconds',
                        'weight', 'weight_unit', 'weight_mode', 'weight_note', 'rest_seconds'
                    ]))->all(),
                ])->all(),
            ])->all();
        }

        return $data;
    }
}
