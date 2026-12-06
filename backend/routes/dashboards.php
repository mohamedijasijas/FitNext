<?php

use App\Http\Controllers\GymDashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member'])->group(function (): void {
    Route::get('my-dashboard', [GymDashboardController::class, 'member'])->middleware('gym.roles:member');
    Route::get('staff-dashboard', [GymDashboardController::class, 'staff'])->middleware('gym.roles:owner,admin,trainer');
});
