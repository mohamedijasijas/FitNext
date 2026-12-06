<?php

namespace App\Models;

use App\Enums\GymRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GymMembership extends Model
{
    use HasFactory;

    protected $fillable = ['gym_id', 'user_id', 'roles', 'status', 'joined_at'];

    protected function casts(): array
    {
        return ['roles' => 'array', 'joined_at' => 'datetime'];
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasAnyRole(array $roles): bool
    {
        return count(array_intersect($this->roles ?? [], $roles)) > 0;
    }

    public function permissions(): array
    {
        $manage = $this->hasAnyRole([GymRole::Owner->value, GymRole::Admin->value]);

        return ['gym.view' => true, 'gym.update' => $manage];
    }
}
