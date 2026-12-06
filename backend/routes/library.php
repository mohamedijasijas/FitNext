<?php

use App\Http\Controllers\GymLibraryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member', 'gym.roles:owner,admin,trainer'])->group(function (): void {
    Route::get('exercise-options', [GymLibraryController::class, 'options']);
    Route::get('equipment', [GymLibraryController::class, 'equipmentIndex']);
    Route::get('equipment/{equipmentId}', [GymLibraryController::class, 'equipmentShow'])->whereNumber('equipmentId');
    Route::get('exercises', [GymLibraryController::class, 'exerciseIndex']);
    Route::get('exercises/{exerciseId}', [GymLibraryController::class, 'exerciseShow'])->whereNumber('exerciseId');
    Route::post('exercises', [GymLibraryController::class, 'exerciseStore']);
    Route::patch('exercises/{exerciseId}', [GymLibraryController::class, 'exerciseUpdate'])->whereNumber('exerciseId');
    Route::middleware('gym.roles:owner,admin')->group(function (): void {
        Route::post('equipment', [GymLibraryController::class, 'equipmentStore']);
        Route::patch('equipment/{equipmentId}', [GymLibraryController::class, 'equipmentUpdate'])->whereNumber('equipmentId');
        Route::patch('equipment/{equipmentId}/status', [GymLibraryController::class, 'equipmentStatus'])->whereNumber('equipmentId');
        Route::patch('exercises/{exerciseId}/status', [GymLibraryController::class, 'exerciseStatus'])->whereNumber('exerciseId');
    });
});
