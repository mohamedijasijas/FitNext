<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SessionSubstitution extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected function casts(): array
    {
        return ['exercise_position' => 'integer', 'original_entry' => 'array', 'replacement_entry' => 'array', 'changed_at' => 'datetime'];
    }
}
