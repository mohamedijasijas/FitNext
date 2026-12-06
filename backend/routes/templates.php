<?php

use App\Http\Controllers\WorkoutTemplateController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}/workout-templates')->middleware(['auth:sanctum', 'user.active', 'gym.member', 'gym.roles:owner,admin,trainer'])->group(function (): void {
    Route::get('/', [WorkoutTemplateController::class, 'index']);
    Route::post('/', [WorkoutTemplateController::class, 'store']);
    Route::get('{templateId}', [WorkoutTemplateController::class, 'show'])->whereNumber('templateId');
    Route::patch('{templateId}', [WorkoutTemplateController::class, 'update'])->whereNumber('templateId');
    Route::put('{templateId}/structure', [WorkoutTemplateController::class, 'structure'])->whereNumber('templateId');
    Route::post('{templateId}/publish', [WorkoutTemplateController::class, 'publish'])->whereNumber('templateId');
    Route::post('{templateId}/duplicate', [WorkoutTemplateController::class, 'duplicate'])->whereNumber('templateId');
    Route::post('{templateId}/archive', [WorkoutTemplateController::class, 'archive'])->whereNumber('templateId');
});
