<?php

namespace App\Enums;

enum GymRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Trainer = 'trainer';
    case Member = 'member';
}
