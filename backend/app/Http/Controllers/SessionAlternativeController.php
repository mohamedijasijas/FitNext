<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Models\GymMedia;
use App\Services\GymMediaService;
use App\Services\SessionAlternativeService;
use App\Services\WorkoutSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

class SessionAlternativeController
{
    public function __construct(private SessionAlternativeService $alternatives, private WorkoutSessionService $sessions) {}

    public function options(Request $request, Gym $gym, int $sessionId, int $exercisePosition)
    {
        $result = $this->alternatives->options($gym, $request->user(), $sessionId, $exercisePosition);
        return response()->json(['data' => $result['options'], 'meta' => ['session_revision' => $result['session_revision']]]);
    }
    public function replace(Request $request, Gym $gym, int $sessionId, int $exercisePosition)
    {
        $input = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'alternative_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'in:equipment_busy,equipment_unavailable,trainer_approved_change'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $session = $this->alternatives->replace($gym, $request->user(), $sessionId, $exercisePosition, Arr::only($input, ['revision', 'alternative_id', 'reason', 'notes']));
        return response()->json(['data' => $this->sessions->detail($session)]);
    }
    public function media(Request $request, Gym $gym, int $sessionId, int $mediaId)
    {
        $member = $this->sessions->member($gym, $request->user());
        $session = $this->sessions->query($gym, $member->id)->findOrFail($sessionId);
        abort_unless($session->status === 'in_progress', 403);
        $this->sessions->eligible($gym, $session);
        $media = GymMedia::where('gym_id', $gym->id)->where('target_type', 'exercise')->findOrFail($mediaId);
        $allowed = false;
        foreach ($session->workout_snapshot['day']['exercises'] as $entry) {
            if ((int) $entry['exercise_id'] === (int) $media->target_id && in_array($mediaId, array_map('intval', $entry['exercise']['media_ids'] ?? []), true)) { $allowed = true; }
        }
        abort_unless($allowed, 404);
        $disk = Storage::disk('local'); abort_unless($disk->exists($media->path), 404);
        return response()->file($disk->path($media->path), ['Content-Type' => $media->mime_type,
            'Content-Disposition' => 'inline; filename="media-'.$media->id.'.'.GymMediaService::MIME_EXTENSIONS[$media->mime_type].'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
