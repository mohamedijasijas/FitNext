<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkoutFeedback extends Model
{
    protected $table = 'workout_feedback';
    protected $guarded = [];
    protected function casts(): array
    {
        return ['effort' => 'integer', 'needs_help' => 'boolean', 'revision' => 'integer', 'reviewed_at' => 'datetime'];
    }
}
