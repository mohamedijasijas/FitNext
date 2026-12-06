<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MemberPlanVersion extends Model
{
    protected $guarded = [];
    protected $hidden = ['sources', 'draft_slot'];
    protected function casts(): array
    {
        return ['document' => 'array', 'sources' => 'array', 'snapshot' => 'array', 'version_no' => 'integer', 'published_at' => 'datetime'];
    }
}
