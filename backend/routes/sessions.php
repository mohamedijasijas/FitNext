<?php

use App\Http\Controllers\WorkoutSessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member'])->group(function (): void {
    Route::prefix('my-sessions')->middleware('gym.roles:member')->group(function (): void {
        Route::get('/', [WorkoutSessionController::class, 'mine']);
        Route::post('/', [WorkoutSessionController::class, 'start']);
        Route::get('{sessionId}', [WorkoutSessionController::class, 'show'])->whereNumber('sessionId');
        Route::put('{sessionId}/exercises/{exercisePosition}/sets/{setPosition}', [WorkoutSessionController::class, 'record'])->whereNumber(['sessionId', 'exercisePosition', 'setPosition']);
        Route::post('{sessionId}/complete', [WorkoutSessionController::class, 'complete'])->whereNumber('sessionId');
        Route::post('{sessionId}/abandon', [WorkoutSessionController::class, 'abandon'])->whereNumber('sessionId');
    });
    Route::prefix('members/{memberId}/sessions')->where(['memberId' => '[0-9]+'])->middleware('gym.roles:owner,admin,trainer')->group(function (): void {
        Route::get('/', [WorkoutSessionController::class, 'staffHistory']);
        Route::get('{sessionId}', [WorkoutSessionController::class, 'staffShow'])->whereNumber('sessionId');
    });
});
