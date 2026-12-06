<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkoutSchedule extends Model
{
    protected $guarded = [];
    protected function casts(): array
    {
        return ['workout_date' => 'date:Y-m-d', 'revision' => 'integer', 'day_position' => 'integer', 'version_id' => 'integer'];
    }
}
