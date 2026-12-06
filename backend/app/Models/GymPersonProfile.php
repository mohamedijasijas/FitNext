<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GymPersonProfile extends Model
{
    protected $fillable = ['membership_id', 'display_name', 'phone', 'staff_notes'];
}
