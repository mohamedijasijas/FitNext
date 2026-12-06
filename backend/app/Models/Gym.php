<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gym extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'timezone', 'country_code', 'address', 'contact_email', 'contact_phone'];

    public function memberships(): HasMany
    {
        return $this->hasMany(GymMembership::class);
    }
}
