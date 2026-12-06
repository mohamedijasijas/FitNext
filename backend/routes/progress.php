<?php

use App\Http\Controllers\WorkoutProgressController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member'])->group(function (): void {
    Route::prefix('my-progress')->middleware('gym.roles:member')->group(function (): void {
        Route::get('/', [WorkoutProgressController::class, 'mine']);
        Route::get('exercises', [WorkoutProgressController::class, 'myExercises']);
        Route::get('exercises/{exerciseId}', [WorkoutProgressController::class, 'myExercise'])->whereNumber('exerciseId');
    });
    Route::prefix('members/{memberId}/progress')->where(['memberId' => '[0-9]+'])->middleware('gym.roles:owner,admin,trainer')->group(function (): void {
        Route::get('/', [WorkoutProgressController::class, 'staff']);
        Route::get('exercises', [WorkoutProgressController::class, 'staffExercises']);
        Route::get('exercises/{exerciseId}', [WorkoutProgressController::class, 'staffExercise'])->whereNumber('exerciseId');
    });
});
