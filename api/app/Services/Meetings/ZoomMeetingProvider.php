<?php

namespace App\Services\Meetings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Zoom server-to-server OAuth.
 *
 * Needs a Zoom "Server-to-Server OAuth" app with the meeting:write scope:
 * ZOOM_ACCOUNT_ID, ZOOM_CLIENT_ID, ZOOM_CLIENT_SECRET.
 */
class ZoomMeetingProvider implements MeetingProvider
{
    public function key(): string
    {
        return 'zoom';
    }

    public function isConfigured(): bool
    {
        return (bool) (config('eduverse.meetings.zoom.account_id')
            && config('eduverse.meetings.zoom.client_id')
            && config('eduverse.meetings.zoom.client_secret'));
    }

    public function create(array $data): MeetingResult
    {
        $this->assertConfigured();

        $response = Http::withToken($this->token())
            ->acceptJson()
            ->post('https://api.zoom.us/v2/users/me/meetings', [
                'topic' => $data['topic'],
                'type' => 2,
                'start_time' => $this->startTime($data['starts_at']),
                'duration' => (int) ($data['duration_minutes'] ?? 60),
                'timezone' => $data['timezone'] ?? 'Africa/Cairo',
                'agenda' => $data['agenda'] ?? '',
                'settings' => [
                    'join_before_host' => true,
                    'waiting_room' => false,
                    'approval_type' => 2,
                    'audio' => 'both',
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Zoom rejected the meeting: '.$response->body());
        }

        $body = $response->json();

        return new MeetingResult(
            provider: $this->key(),
            joinUrl: (string) ($body['join_url'] ?? ''),
            providerMeetingId: (string) ($body['id'] ?? ''),
            password: $body['password'] ?? null,
            raw: $body,
        );
    }

    public function update(string $providerMeetingId, array $data): MeetingResult
    {
        $this->assertConfigured();

        $response = Http::withToken($this->token())
            ->acceptJson()
            ->patch('https://api.zoom.us/v2/meetings/'.$providerMeetingId, [
                'topic' => $data['topic'] ?? null,
                'start_time' => isset($data['starts_at']) ? $this->startTime($data['starts_at']) : null,
                'duration' => isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Zoom rejected the update: '.$response->body());
        }

        return new MeetingResult(
            provider: $this->key(),
            joinUrl: (string) ($response->json('join_url') ?? ''),
            providerMeetingId: $providerMeetingId,
        );
    }

    public function cancel(string $providerMeetingId): void
    {
        $this->assertConfigured();

        Http::withToken($this->token())->delete('https://api.zoom.us/v2/meetings/'.$providerMeetingId);
    }

    protected function token(): string
    {
        $cacheKey = 'zoom:s2s:'.md5((string) config('eduverse.meetings.zoom.client_id'));

        return Cache::remember($cacheKey, 3000, function () {
            $response = Http::asForm()
                ->withBasicAuth(
                    (string) config('eduverse.meetings.zoom.client_id'),
                    (string) config('eduverse.meetings.zoom.client_secret'),
                )
                ->post('https://zoom.us/oauth/token', [
                    'grant_type' => 'account_credentials',
                    'account_id' => (string) config('eduverse.meetings.zoom.account_id'),
                ]);

            if ($response->failed() || ! $response->json('access_token')) {
                throw new RuntimeException('Zoom OAuth failed: '.$response->body());
            }

            return (string) $response->json('access_token');
        });
    }

    protected function startTime(\DateTimeInterface|string $value): string
    {
        return $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d\TH:i:s')
            : (string) $value;
    }

    protected function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new MeetingNotConfiguredException($this->key());
        }
    }
}
