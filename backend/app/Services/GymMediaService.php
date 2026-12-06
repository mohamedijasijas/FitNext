<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GymMediaService
{
    public const MIME_EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/webm' => 'webm'];

    public function __construct(private GymAssetsAccess $access) {}

    public function find(Gym $gym, int $id): GymMedia
    {
        return GymMedia::where('gym_id', $gym->id)->findOrFail($id);
    }

    public function upload(Gym $gym, User $user, string $type, int $id, UploadedFile $file, ?string $label): GymMedia
    {
        $path = null;
        try {
            return DB::transaction(function () use ($gym, $user, $type, $id, $file, $label, &$path): GymMedia {
                $actor = $this->access->actor($gym, $user, true);
                $this->access->target($gym, $type, $id, $actor, true);
                $mime = $file->getMimeType();
                abort_unless(isset(self::MIME_EXTENSIONS[$mime]), 422, 'Unsupported media type.');
                $kind = str_starts_with($mime, 'image/') ? 'image' : 'video';
                if ($type === 'equipment' && $kind !== 'image') {
                    throw ValidationException::withMessages(['file' => ['Equipment accepts images only.']]);
                }
                $query = GymMedia::where('gym_id', $gym->id)->where('target_type', $type)->where('target_id', $id);
                if ((clone $query)->count() >= 10) {
                    throw ValidationException::withMessages(['file' => ['A maximum of 10 active media files is allowed per item.']]);
                }
                $relative = 'fitnext-media/'.$gym->id.'/'.Str::uuid().'.'.self::MIME_EXTENSIONS[$mime];
                $stored = Storage::disk('local')->putFileAs(dirname($relative), $file, basename($relative), ['visibility' => 'private']);
                abort_unless($stored, 500, 'Media could not be stored.');
                $path = $relative;

                return GymMedia::create([
                    'gym_id' => $gym->id, 'target_type' => $type, 'target_id' => $id,
                    'kind' => $kind, 'label' => $label, 'path' => $path, 'mime_type' => $mime,
                    'size_bytes' => $file->getSize(), 'uploaded_by' => $user->id,
                    'is_primary' => ! (clone $query)->where('kind', $kind)->where('is_primary', true)->exists(),
                ]);
            }); // No retry around filesystem side effects.
        } catch (\Throwable $exception) {
            if ($path !== null) {
                try {
                    if (! Storage::disk('local')->delete($path)) { Log::warning('Failed-upload media cleanup needed.', ['path' => $path]); }
                } catch (\Throwable $cleanup) { Log::warning('Failed-upload media cleanup needed.', ['path' => $path]); }
            }
            throw $exception;
        }
    }

    public function primary(Gym $gym, User $user, int $id): GymMedia
    {
        return DB::transaction(function () use ($gym, $user, $id): GymMedia {
            $actor = $this->access->actor($gym, $user, true);
            $item = $this->find($gym, $id);
            $this->access->target($gym, $item->target_type, $item->target_id, $actor, true);
            GymMedia::where('gym_id', $gym->id)->where('target_type', $item->target_type)->where('target_id', $item->target_id)->where('kind', $item->kind)->where('id', '!=', $item->id)->update(['is_primary' => false]);
            $item->update(['is_primary' => true]);

            return $item;
        }, 3);
    }

    public function delete(Gym $gym, User $user, int $id): void
    {
        $item = DB::transaction(function () use ($gym, $user, $id): GymMedia {
            $actor = $this->access->actor($gym, $user, true);
            $item = $this->find($gym, $id);
            // Managers may delete media from archived targets too; trainers cannot.
            $this->access->target($gym, $item->target_type, $item->target_id, $actor);
            abort_if($item->target_type === 'equipment' && ! $actor->hasAnyRole(['owner', 'admin']), 403);
            $item->delete();
            if ($item->is_primary) {
                $next = GymMedia::where('gym_id', $gym->id)->where('target_type', $item->target_type)->where('target_id', $item->target_id)->where('kind', $item->kind)->orderBy('id')->first();
                $next?->update(['is_primary' => true]);
            }

            return $item;
        }, 3);
        $this->purge($item);
    }

    public function purge(GymMedia $item): bool
    {
        if (! $item->trashed()) { return false; }
        try {
            $disk = Storage::disk('local');
            if ($disk->exists($item->path) && ! $disk->delete($item->path)) { return false; }
            $item->forceDelete();

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Deleted media pending file cleanup.', ['media_id' => $item->id]);

            return false;
        }
    }
}
