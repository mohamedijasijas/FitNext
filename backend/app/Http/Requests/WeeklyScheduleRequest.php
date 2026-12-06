<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WeeklyScheduleRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return ['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'],
            'version_id' => ['required', 'integer', 'min:1'], 'notes' => ['nullable', 'string', 'max:2000'],
            'pattern' => ['required', 'array', 'list', 'min:1', 'max:7'],
            'pattern.*' => ['required', 'array:weekday,day_position'],
            'pattern.*.weekday' => ['required', 'integer', 'min:1', 'max:7', 'distinct'],
            'pattern.*.day_position' => ['required', 'integer', 'min:1', 'max:14']];
    }
}
