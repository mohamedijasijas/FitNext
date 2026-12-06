<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class MemberPlanDocumentRequest extends WorkoutTemplateStructureRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'goal' => ['sometimes', 'nullable', 'string', 'max:200'],
            'difficulty' => ['required', Rule::in(['beginner', 'intermediate', 'advanced'])],
        ];
    }
}
