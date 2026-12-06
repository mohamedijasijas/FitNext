<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutTemplate extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['revision' => 'integer', 'published_at' => 'datetime']; }
    public function days(): HasMany { return $this->hasMany(WorkoutTemplateDay::class, 'template_id')->orderBy('position'); }
}
