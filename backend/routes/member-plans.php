<?php

use App\Http\Controllers\MemberPlanController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/gyms/{gym}')->middleware(['auth:sanctum', 'user.active', 'gym.member'])->group(function (): void {
    Route::get('my-plan', [MemberPlanController::class, 'mine']);
    Route::get('my-plan/media/{mediaId}/content', [MemberPlanController::class, 'media'])->whereNumber('mediaId');
    Route::prefix('members/{memberId}/plan')->where(['memberId' => '[0-9]+'])->middleware('gym.roles:owner,admin,trainer')->group(function (): void {
        Route::get('/', [MemberPlanController::class, 'show']);
        Route::get('versions', [MemberPlanController::class, 'versions']);
        Route::post('versions', [MemberPlanController::class, 'create']);
        Route::get('versions/{versionId}', [MemberPlanController::class, 'versionShow'])->whereNumber('versionId');
        Route::put('versions/{versionId}', [MemberPlanController::class, 'update'])->whereNumber('versionId');
        Route::post('versions/{versionId}/publish', [MemberPlanController::class, 'publish'])->whereNumber('versionId');
        Route::post('versions/{versionId}/activate', [MemberPlanController::class, 'activate'])->whereNumber('versionId');
        Route::post('versions/{versionId}/revise', [MemberPlanController::class, 'revise'])->whereNumber('versionId');
        Route::delete('versions/{versionId}', [MemberPlanController::class, 'discard'])->whereNumber('versionId');
        Route::post('deactivate', [MemberPlanController::class, 'deactivate']);
    });
});
