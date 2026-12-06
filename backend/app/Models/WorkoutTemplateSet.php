<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkoutTemplateSet extends Model
{
    protected $guarded = [];
    protected function casts(): array
    {
        return ['position' => 'integer', 'weight' => 'decimal:2', 'reps_min' => 'integer', 'reps_max' => 'integer', 'duration_seconds' => 'integer', 'rest_seconds' => 'integer'];
    }
}
