<?php

use App\Http\Controllers\WorkoutFeedbackController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member'])->group(function (): void {
    Route::prefix('my-sessions/{sessionId}/feedback')->where(['sessionId' => '[0-9]+'])->middleware('gym.roles:member')->group(function (): void {
        Route::get('/', [WorkoutFeedbackController::class, 'mine']);
        Route::put('/', [WorkoutFeedbackController::class, 'save']);
    });
    Route::middleware('gym.roles:owner,admin,trainer')->group(function (): void {
        Route::get('session-feedback', [WorkoutFeedbackController::class, 'queue']);
        Route::get('members/{memberId}/sessions/{sessionId}/feedback', [WorkoutFeedbackController::class, 'staffShow'])->whereNumber(['memberId', 'sessionId']);
        Route::put('members/{memberId}/sessions/{sessionId}/feedback/review', [WorkoutFeedbackController::class, 'review'])->whereNumber(['memberId', 'sessionId']);
    });
});
