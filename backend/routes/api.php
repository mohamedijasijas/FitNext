<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GymController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', fn () => response()->json(['message' => 'FitNext API is ready.', 'data' => ['module' => 'foundation', 'version' => 1]]));
    Route::prefix('auth')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:registration');
        Route::post('token', [AuthController::class, 'token'])->middleware('throttle:login');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:passwords');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:passwords');
    });
    Route::middleware(['auth:sanctum', 'user.active'])->group(function (): void {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('auth/token/logout', [AuthController::class, 'revokeCurrentToken']);
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('gyms', [GymController::class, 'index']);
        Route::post('gyms', [GymController::class, 'store'])->middleware('throttle:gym-create');
        Route::prefix('gyms/{gym}')->middleware('gym.member')->group(function (): void {
            Route::get('/', [GymController::class, 'show']);
            Route::get('context', [GymController::class, 'context']);
            Route::patch('/', [GymController::class, 'update'])->middleware('gym.roles:owner,admin');
        });
    });
});

require __DIR__.'/people.php';

require __DIR__.'/library.php';

require __DIR__.'/assets.php';

require __DIR__.'/templates.php';

require __DIR__.'/member-plans.php';

require __DIR__.'/schedules.php';

require __DIR__.'/sessions.php';

require __DIR__.'/session-alternatives.php';

require __DIR__.'/progress.php';

require __DIR__.'/feedback.php';

require __DIR__.'/dashboards.php';

require __DIR__.'/weekly-schedules.php';
