<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GymMedia extends Model
{
    use SoftDeletes;
    protected $table = 'gym_media';
    protected $guarded = [];
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'size_bytes' => 'integer'];
    }
}
