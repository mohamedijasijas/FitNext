<?php

namespace App\Http\Requests;

use App\Services\GymLibraryService;
use Illuminate\Validation\Rule;

class GymExerciseRequest extends GymLibraryRequest
{
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'required', 'string', 'max:150'],
            'primary_muscle' => [$presence, 'required', Rule::in(GymLibraryService::MUSCLES)],
            'secondary_muscles' => ['sometimes', 'array', 'list', 'max:11'],
            'secondary_muscles.*' => ['required', 'string', 'distinct', Rule::in(GymLibraryService::MUSCLES)],
            'exercise_type' => [$presence, 'required', Rule::in(GymLibraryService::TYPES)],
            'difficulty' => [$presence, 'required', Rule::in(GymLibraryService::DIFFICULTIES)],
            'instructions' => [$presence, 'required', 'string', 'max:10000'],
            'coaching_cues' => ['sometimes', 'array', 'list', 'max:10'],
            'coaching_cues.*' => ['required', 'string', 'max:500'],
            'equipment_ids' => ['sometimes', 'array', 'list', 'max:20'],
            'equipment_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'image_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:https'],
            'demo_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:https'],
        ] + $this->protectedFields();
    }
}
