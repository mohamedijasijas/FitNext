<?php

use App\Http\Controllers\GymAlternativeController;
use App\Http\Controllers\GymMediaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member', 'gym.roles:owner,admin,trainer'])->group(function (): void {
    foreach (['exercises' => 'exercise', 'equipment' => 'equipment'] as $path => $type) {
        Route::get($path.'/{targetId}/media', [GymMediaController::class, 'index'])->whereNumber('targetId')->defaults('media_target', $type);
        Route::post($path.'/{targetId}/media', [GymMediaController::class, 'store'])->whereNumber('targetId')->defaults('media_target', $type)->middleware('throttle:30,1');
    }
    Route::get('media/{mediaId}/content', [GymMediaController::class, 'content'])->whereNumber('mediaId');
    Route::put('media/{mediaId}/primary', [GymMediaController::class, 'primary'])->whereNumber('mediaId');
    Route::delete('media/{mediaId}', [GymMediaController::class, 'destroy'])->whereNumber('mediaId');
    Route::get('exercises/{exerciseId}/alternatives', [GymAlternativeController::class, 'index'])->whereNumber('exerciseId');
    Route::put('exercises/{exerciseId}/alternatives/{alternativeId}', [GymAlternativeController::class, 'approve'])->whereNumber('exerciseId')->whereNumber('alternativeId');
    Route::delete('exercises/{exerciseId}/alternatives/{alternativeId}', [GymAlternativeController::class, 'destroy'])->whereNumber('exerciseId')->whereNumber('alternativeId');
    Route::get('members/{memberId}/exercise-restrictions', [GymAlternativeController::class, 'restrictions'])->whereNumber('memberId');
    Route::put('members/{memberId}/exercise-restrictions/{exerciseId}', [GymAlternativeController::class, 'restrict'])->whereNumber('memberId')->whereNumber('exerciseId');
    Route::delete('members/{memberId}/exercise-restrictions/{exerciseId}', [GymAlternativeController::class, 'unrestrict'])->whereNumber('memberId')->whereNumber('exerciseId');
});
