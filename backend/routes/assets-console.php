<?php

use App\Models\GymMedia;
use App\Services\GymMediaService;
use Illuminate\Support\Facades\Artisan;

Artisan::command('fitnext:purge-deleted-media', function (): int {
    $removed = 0;
    $pending = 0;
    GymMedia::onlyTrashed()->orderBy('id')->chunkById(100, function ($items) use (&$removed, &$pending): void {
        foreach ($items as $item) {
            if (app(GymMediaService::class)->purge($item)) { $removed++; }
            else { $pending++; }
        }
    });
    $this->info("Deleted media purged: {$removed}. Still pending: {$pending}.");

    return $pending === 0 ? 0 : 1;
})->purpose('Retry private file cleanup for media already deleted through the API.');
