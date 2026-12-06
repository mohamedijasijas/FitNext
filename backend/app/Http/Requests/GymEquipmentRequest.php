<?php

namespace App\Http\Requests;

class GymEquipmentRequest extends GymLibraryRequest
{
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'required', 'string', 'max:150'],
            'code' => [$presence, 'required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/'],
            'location' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'image_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:https'],
        ] + $this->protectedFields();
    }
}
