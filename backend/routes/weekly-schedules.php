<?php

use App\Http\Controllers\WeeklyScheduleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}/members/{memberId}/schedule-patterns')->where(['memberId' => '[0-9]+'])
    ->middleware(['auth:sanctum', 'user.active', 'gym.member', 'gym.roles:owner,admin,trainer'])->group(function (): void {
        Route::post('preview', [WeeklyScheduleController::class, 'preview']);
        Route::post('/', [WeeklyScheduleController::class, 'create']);
    });
