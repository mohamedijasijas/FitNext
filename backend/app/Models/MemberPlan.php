<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberPlan extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['revision' => 'integer', 'next_version_no' => 'integer']; }
    public function versions(): HasMany { return $this->hasMany(MemberPlanVersion::class, 'plan_id')->orderByDesc('version_no'); }
}
