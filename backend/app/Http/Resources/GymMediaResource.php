<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GymMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'gym_id' => $this->gym_id,
            'target_type' => $this->target_type, 'target_id' => $this->target_id,
            'kind' => $this->kind, 'label' => $this->label,
            'mime_type' => $this->mime_type, 'size_bytes' => $this->size_bytes,
            'is_primary' => $this->is_primary, 'uploaded_by' => $this->uploaded_by,
            'content_url' => url('/api/v1/gyms/'.$this->gym_id.'/media/'.$this->id.'/content'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
