<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_active, 403, 'Your account is inactive.');
        // API tokens are revoked on reset/logout-all. Browser sessions also need a version check.
        if ($user->currentAccessToken() instanceof TransientToken) {
            if ($request->hasSession() && Auth::guard('web')->viaRemember()) {
                $request->session()->put('auth_version', $user->auth_version);
            }
            abort_unless($request->hasSession() && $request->session()->get('auth_version') === $user->auth_version, 401, 'Your session has expired. Please log in again.');
        }

        return $next($request);
    }
}
