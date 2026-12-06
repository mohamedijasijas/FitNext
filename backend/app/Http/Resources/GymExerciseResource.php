<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GymExerciseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'gym_id' => $this->gym_id, 'name' => $this->name,
            'primary_muscle' => $this->primary_muscle, 'secondary_muscles' => $this->secondary_muscles,
            'exercise_type' => $this->exercise_type, 'difficulty' => $this->difficulty,
            'instructions' => $this->instructions, 'coaching_cues' => $this->coaching_cues,
            'image_url' => $this->image_url, 'demo_url' => $this->demo_url,
            'status' => $this->status,
            'equipment' => GymEquipmentResource::collection($this->equipment),
            'equipment_available' => $this->equipment->every(fn ($item) => $item->status === 'available'),
            'created_by' => $this->created_by, 'updated_by' => $this->updated_by,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
