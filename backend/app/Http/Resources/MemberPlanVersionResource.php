<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberPlanVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id, 'plan_id' => $this->plan_id, 'version_no' => $this->version_no,
            'name' => $this->name, 'status' => $this->status,
            'source_template_id' => $this->source_template_id, 'source_version_id' => $this->source_version_id,
            'created_by' => $this->created_by, 'published_by' => $this->published_by,
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
        if (array_key_exists('document', $this->resource->getAttributes())) {
            $data['document'] = $this->document;
            $data['snapshot'] = $this->snapshot;
        }

        return $data;
    }
}
