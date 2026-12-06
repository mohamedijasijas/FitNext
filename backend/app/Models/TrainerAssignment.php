<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainerAssignment extends Model
{
    protected $fillable = ['gym_id', 'member_id', 'trainer_id', 'assigned_by'];

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(GymPerson::class, 'trainer_id');
    }
}
