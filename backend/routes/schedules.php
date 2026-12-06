<?php

use App\Http\Controllers\WorkoutScheduleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member'])->group(function (): void {
    Route::get('my-workouts/today', [WorkoutScheduleController::class, 'today']);
    Route::get('my-workouts/calendar', [WorkoutScheduleController::class, 'mine']);
    Route::get('my-workouts/{date}', [WorkoutScheduleController::class, 'myDay']);
    Route::prefix('members/{memberId}/schedule')->where(['memberId' => '[0-9]+'])->middleware('gym.roles:owner,admin,trainer')->group(function (): void {
        Route::get('/', [WorkoutScheduleController::class, 'index']);
        Route::get('{date}', [WorkoutScheduleController::class, 'show']);
        Route::put('{date}', [WorkoutScheduleController::class, 'save']);
        Route::delete('{date}', [WorkoutScheduleController::class, 'cancel']);
    });
});
