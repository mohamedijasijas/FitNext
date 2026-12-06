<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkoutSession extends Model
{
    protected $guarded = [];
    protected $hidden = ['active_slot'];
    protected function casts(): array
    {
        return ['workout_date' => 'date:Y-m-d', 'revision' => 'integer', 'schedule_revision' => 'integer',
            'workout_snapshot' => 'array', 'set_results' => 'array', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
