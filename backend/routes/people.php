<?php

use App\Http\Controllers\GymPeopleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member'])->group(function (): void {
    foreach (['members' => 'member', 'trainers' => 'trainer'] as $path => $role) {
        Route::get($path, [GymPeopleController::class, 'index'])->defaults('people_role', $role);
        Route::post($path, [GymPeopleController::class, 'store'])->defaults('people_role', $role);
        Route::get($path.'/{personId}', [GymPeopleController::class, 'show'])->whereNumber('personId')->defaults('people_role', $role);
        Route::patch($path.'/{personId}', [GymPeopleController::class, 'update'])->whereNumber('personId')->defaults('people_role', $role);
        Route::patch($path.'/{personId}/status', [GymPeopleController::class, 'status'])->whereNumber('personId')->defaults('people_role', $role);
    }
    Route::put('members/{personId}/trainer', [GymPeopleController::class, 'assign'])->whereNumber('personId');
    Route::get('members/{personId}/trainer-history', [GymPeopleController::class, 'history'])->whereNumber('personId');
});
