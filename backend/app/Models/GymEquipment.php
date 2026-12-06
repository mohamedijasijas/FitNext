<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GymEquipment extends Model
{
    protected $table = 'gym_equipment';
    protected $fillable = ['gym_id', 'name', 'code', 'location', 'description', 'image_url', 'status', 'created_by'];

    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(GymExercise::class, 'gym_exercise_equipment', 'equipment_id', 'exercise_id');
    }
}
