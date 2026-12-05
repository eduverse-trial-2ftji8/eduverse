<?php

namespace App\Services\Meetings;

use App\Models\LiveSession;
use App\Models\User;

/**
 * Minimal LiveKit access-token minter (JWT HS256) so the platform can hand a
 * student a room token without an SDK. Requires LIVEKIT_URL / API_KEY /
 * API_SECRET; without them the caller gets a clear configuration error.
 */
class LiveKitTokenService
{
    public function configured(): bool
    {
        return (string) config('eduverse.meetings.livekit.url') !== ''
            && (string) config('eduverse.meetings.livekit.api_key') !== ''
            && (string) config('eduverse.meetings.livekit.api_secret') !== '';
    }

    public function token(LiveSession $session, User $user, bool $canPublish = false): array
    {
        if (! $this->configured()) {
            throw new \RuntimeException('LiveKit is not configured (LIVEKIT_URL, LIVEKIT_API_KEY, LIVEKIT_API_SECRET).');
        }

        $now = time();
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = [
            'iss' => (string) config('eduverse.meetings.livekit.api_key'),
            'sub' => (string) $user->id,
            'name' => $user->name,
            'nbf' => $now - 10,
            'exp' => $now + 3600,
            'video' => [
                'room' => $session->room_name,
                'roomJoin' => true,
                'canPublish' => $canPublish,
                'canSubscribe' => true,
                'canPublishData' => true,
            ],
        ];

        $segments = [$this->b64(json_encode($header)), $this->b64(json_encode($payload))];
        $signature = hash_hmac('sha256', implode('.', $segments), (string) config('eduverse.meetings.livekit.api_secret'), true);
        $segments[] = $this->b64($signature);

        return [
            'url' => config('eduverse.meetings.livekit.url'),
            'token' => implode('.', $segments),
            'room' => $session->room_name,
        ];
    }

    protected function b64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
