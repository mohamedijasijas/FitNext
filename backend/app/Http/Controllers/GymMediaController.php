<?php

namespace App\Http\Controllers;

use App\Http\Resources\GymMediaResource;
use App\Models\Gym;
use App\Models\GymMedia;
use App\Services\GymAssetsAccess;
use App\Services\GymMediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GymMediaController
{
    public function __construct(private GymAssetsAccess $access, private GymMediaService $media) {}

    public function index(Request $request, Gym $gym, int $targetId, string $media_target)
    {
        $actor = $this->access->actor($gym, $request->user());
        $this->access->target($gym, $media_target, $targetId, $actor);

        return GymMediaResource::collection(GymMedia::where('gym_id', $gym->id)->where('target_type', $media_target)->where('target_id', $targetId)->orderByDesc('is_primary')->orderBy('id')->get());
    }

    public function store(Request $request, Gym $gym, int $targetId, string $media_target)
    {
        $actor = $this->access->actor($gym, $request->user());
        $this->access->target($gym, $media_target, $targetId, $actor, true);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:51200', 'mimetypes:'.implode(',', array_keys(GymMediaService::MIME_EXTENSIONS))],
            'label' => ['nullable', 'string', 'max:150'],
        ] + array_fill_keys(['id', 'path', 'disk', 'gym_id', 'target_type', 'target_id', 'mime_type', 'kind', 'is_primary', 'uploaded_by'], ['prohibited']));
        $file = $request->file('file');
        if (str_starts_with($file->getMimeType(), 'image/')) {
            $request->validate(['file' => ['image', 'max:5120', 'dimensions:max_width=6000,max_height=6000']]);
        }
        $item = $this->media->upload($gym, $request->user(), $media_target, $targetId, $file, $data['label'] ?? null);

        return (new GymMediaResource($item))->response()->setStatusCode(201);
    }

    public function content(Request $request, Gym $gym, int $mediaId)
    {
        $actor = $this->access->actor($gym, $request->user());
        $item = $this->media->find($gym, $mediaId);
        $this->access->target($gym, $item->target_type, $item->target_id, $actor);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($item->path), 404);
        $extension = GymMediaService::MIME_EXTENSIONS[$item->mime_type];

        return response()->file($disk->path($item->path), [
            'Content-Type' => $item->mime_type,
            'Content-Disposition' => 'inline; filename="media-'.$item->id.'.'.$extension.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function primary(Request $request, Gym $gym, int $mediaId)
    {
        return new GymMediaResource($this->media->primary($gym, $request->user(), $mediaId));
    }

    public function destroy(Request $request, Gym $gym, int $mediaId)
    {
        $this->media->delete($gym, $request->user(), $mediaId);

        return response()->noContent();
    }
}
