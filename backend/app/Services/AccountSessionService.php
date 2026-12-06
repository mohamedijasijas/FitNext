<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountSessionService
{
    public function revokeAll(User $user, ?string $password = null): void
    {
        DB::transaction(function () use ($user, $password): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->auth_version++;
            $locked->remember_token = Str::random(60);
            if ($password !== null) {
                $locked->password = $password;
            }
            $locked->save();
            $locked->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $locked->id)->delete();
            }
        });
    }
}
