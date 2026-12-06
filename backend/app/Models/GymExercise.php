<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GymExercise extends Model
{
    protected $fillable = ['gym_id', 'name', 'name_key', 'primary_muscle', 'secondary_muscles', 'exercise_type', 'difficulty', 'instructions', 'coaching_cues', 'image_url', 'demo_url', 'status', 'created_by', 'updated_by'];
    protected $hidden = ['name_key'];

    protected function casts(): array
    {
        return ['secondary_muscles' => 'array', 'coaching_cues' => 'array'];
    }

    public function equipment(): BelongsToMany
    {
        return $this->belongsToMany(GymEquipment::class, 'gym_exercise_equipment', 'exercise_id', 'equipment_id')->orderBy('gym_equipment.id');
    }
}
