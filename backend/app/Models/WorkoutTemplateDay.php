<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutTemplateDay extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['is_rest_day' => 'boolean', 'position' => 'integer']; }
    public function entries(): HasMany { return $this->hasMany(WorkoutTemplateEntry::class, 'day_id')->orderBy('position'); }
}
