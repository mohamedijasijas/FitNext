<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WorkoutSetResultRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:completed,skipped'],
            'reps' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:7200'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:2000', 'decimal:0,2'],
            'weight_unit' => ['nullable', 'in:kg,lb'],
            'weight_mode' => ['nullable', 'in:total,per_hand,assistance,bodyweight'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
