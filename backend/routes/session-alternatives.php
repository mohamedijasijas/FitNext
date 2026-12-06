<?php

use App\Http\Controllers\SessionAlternativeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}/my-sessions')->middleware(['auth:sanctum', 'user.active', 'gym.member', 'gym.roles:member'])->group(function (): void {
    Route::get('{sessionId}/exercises/{exercisePosition}/alternatives', [SessionAlternativeController::class, 'options'])->whereNumber(['sessionId', 'exercisePosition']);
    Route::put('{sessionId}/exercises/{exercisePosition}/alternative', [SessionAlternativeController::class, 'replace'])->whereNumber(['sessionId', 'exercisePosition']);
    Route::get('{sessionId}/media/{mediaId}/content', [SessionAlternativeController::class, 'media'])->whereNumber(['sessionId', 'mediaId']);
});
