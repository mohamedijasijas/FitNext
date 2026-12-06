<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GymPersonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $trainer = $this->trainerLink?->trainer;

        return [
            'id' => $this->id, // Always a membership ID, not a user ID.
            'gym_id' => $this->gym_id,
            'user_id' => $this->user_id,
            'name' => $this->profile?->display_name ?? $this->user->name,
            'email' => $this->user->email,
            'phone' => $this->profile?->phone,
            'staff_notes' => $this->profile?->staff_notes,
            'roles' => $this->roles,
            'status' => $this->status,
            'account_active' => $this->user->is_active,
            'joined_at' => $this->joined_at?->toIso8601String(),
            'trainer' => $trainer ? [
                'id' => $trainer->id,
                'name' => $trainer->profile?->display_name ?? $trainer->user->name,
            ] : null,
        ];
    }
}
