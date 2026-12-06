<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class GymLibraryRequest extends FormRequest
{
    public function authorize(): bool { return true; } // Route middleware + service recheck.

    protected function prepareForValidation(): void
    {
        foreach (['name', 'code'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $value = preg_replace('/\s+/u', ' ', trim($this->input($field)));
                $this->merge([$field => $field === 'code' ? strtoupper($value) : $value]);
            }
        }
    }

    protected function protectedFields(): array
    {
        return array_fill_keys(['id', 'gym_id', 'user_id', 'roles', 'created_by', 'updated_by', 'created_at', 'updated_at', 'status', 'name_key'], ['prohibited']);
    }
}
