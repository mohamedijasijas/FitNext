<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GymExerciseAlternative extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'priority' => 'integer'];
    }

    public function alternative(): BelongsTo
    {
        return $this->belongsTo(GymExercise::class, 'alternative_id');
    }
}
