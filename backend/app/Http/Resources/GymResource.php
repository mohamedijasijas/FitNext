<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GymResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'slug' => $this->slug, 'timezone' => $this->timezone, 'country_code' => $this->country_code, 'address' => $this->address, 'contact_email' => $this->contact_email, 'contact_phone' => $this->contact_phone, 'status' => $this->status, 'created_at' => $this->created_at?->toIso8601String()];
    }
}
