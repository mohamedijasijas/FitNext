<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// Browser login is session based and protected by web middleware / CSRF.
Route::prefix('api/v1/auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('logout', [AuthController::class, 'logout'])->middleware(['auth:sanctum', 'user.active']);
});
