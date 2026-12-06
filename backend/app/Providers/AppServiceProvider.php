<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        ResetPassword::createUrlUsing(fn ($user, string $token): string => rtrim(config('fitnext.frontend_url'), '/').'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));
        RateLimiter::for('login', fn (Request $request) => [Limit::perMinute(5)->by('login-email:'.hash('sha256', strtolower((string) $request->input('email'))).'|'.$request->ip()), Limit::perMinute(30)->by('login-ip:'.$request->ip())]);
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('passwords', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('gym-create', fn (Request $request) => Limit::perMinute(5)->by((string) $request->user()->id));
    }
}
