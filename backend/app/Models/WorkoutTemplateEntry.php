<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutTemplateEntry extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['exercise_snapshot' => 'array', 'position' => 'integer']; }
    public function sets(): HasMany { return $this->hasMany(WorkoutTemplateSet::class, 'entry_id')->orderBy('position'); }
    public function exercise(): BelongsTo { return $this->belongsTo(GymExercise::class, 'exercise_id'); }
}
