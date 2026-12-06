<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkoutTemplateStructureRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $entry = 'days.*.exercises.*';
        $set = $entry.'.sets.*';

        return [
            'revision' => ['required', 'integer', 'min:1'],
            'days' => ['present', 'array', 'list', 'max:14'],
            'days.*' => ['required', 'array:name,is_rest_day,notes,exercises'],
            'days.*.name' => ['required', 'string', 'max:100'],
            'days.*.is_rest_day' => ['sometimes', 'boolean'],
            'days.*.notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'days.*.exercises' => ['present', 'array', 'list', 'max:30'],
            $entry => ['required', 'array:exercise_id,notes,superset_key,sets'],
            $entry.'.exercise_id' => ['required', 'integer', 'min:1'],
            $entry.'.notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            $entry.'.superset_key' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Z][A-Z0-9_-]*$/'],
            $entry.'.sets' => ['required', 'array', 'list', 'min:1', 'max:20'],
            $set => ['required', 'array:set_type,target_type,reps_min,reps_max,duration_seconds,weight,weight_unit,weight_mode,weight_note,rest_seconds'],
            $set.'.set_type' => ['sometimes', Rule::in(['warmup', 'working'])],
            $set.'.target_type' => ['required', Rule::in(['reps', 'time'])],
            $set.'.reps_min' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            $set.'.reps_max' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            $set.'.duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:7200'],
            $set.'.weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:2000', 'decimal:0,2'],
            $set.'.weight_unit' => ['sometimes', 'nullable', Rule::in(['kg', 'lb'])],
            $set.'.weight_mode' => ['sometimes', 'nullable', Rule::in(['total', 'per_hand', 'assistance', 'bodyweight'])],
            $set.'.weight_note' => ['sometimes', 'nullable', 'string', 'max:100'],
            $set.'.rest_seconds' => ['required', 'integer', 'min:0', 'max:1800'],
        ];
    }
}
