<?php

namespace App\Services\Meetings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Meet through the Calendar API.
 *
 * Two credential modes are supported:
 *  - service account JSON (GOOGLE_MEET_CREDENTIALS_PATH) with an impersonated
 *    Workspace user (GOOGLE_MEET_IMPERSONATE);
 *  - OAuth refresh token (GOOGLE_MEET_REFRESH_TOKEN + client id/secret).
 */
class GoogleMeetProvider implements MeetingProvider
{
    public function key(): string
    {
        return 'google_meet';
    }

    public function isConfigured(): bool
    {
        return (bool) ($this->credentialsPath() || config('eduverse.meetings.google_meet.refresh_token'));
    }

    public function create(array $data): MeetingResult
    {
        $this->assertConfigured();

        $start = $this->toDateTime($data['starts_at']);
        $end = (clone $start)->modify('+'.(int) ($data['duration_minutes'] ?? 60).' minutes');

        $response = Http::withToken($this->token())
            ->acceptJson()
            ->post('https://www.googleapis.com/calendar/v3/calendars/'.$this->calendarId().'/events', [
                'summary' => $data['topic'],
                'description' => $data['agenda'] ?? '',
                'start' => ['dateTime' => $start->format('c'), 'timeZone' => $data['timezone'] ?? 'Africa/Cairo'],
                'end' => ['dateTime' => $end->format('c'), 'timeZone' => $data['timezone'] ?? 'Africa/Cairo'],
                'conferenceData' => [
                    'createRequest' => [
                        'requestId' => 'eduverse-'.bin2hex(random_bytes(8)),
                        'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                    ],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Google Calendar rejected the event: '.$response->body());
        }

        $body = $response->json();
        $joinUrl = $body['hangoutLink']
            ?? collect($body['conferenceData']['entryPoints'] ?? [])->firstWhere('entryPointType', 'video')['uri']
            ?? '';

        return new MeetingResult(
            provider: $this->key(),
            joinUrl: (string) $joinUrl,
            providerMeetingId: (string) ($body['id'] ?? ''),
            password: null,
            raw: $body,
        );
    }

    public function update(string $providerMeetingId, array $data): MeetingResult
    {
        $this->assertConfigured();

        $payload = array_filter([
            'summary' => $data['topic'] ?? null,
            'start' => isset($data['starts_at']) ? ['dateTime' => $this->toDateTime($data['starts_at'])->format('c')] : null,
        ]);

        $response = Http::withToken($this->token())
            ->acceptJson()
            ->patch('https://www.googleapis.com/calendar/v3/calendars/'.$this->calendarId().'/events/'.$providerMeetingId, $payload);

        if ($response->failed()) {
            throw new RuntimeException('Google Calendar rejected the update: '.$response->body());
        }

        return new MeetingResult(
            provider: $this->key(),
            joinUrl: (string) ($response->json('hangoutLink') ?? ''),
            providerMeetingId: $providerMeetingId,
        );
    }

    public function cancel(string $providerMeetingId): void
    {
        $this->assertConfigured();

        Http::withToken($this->token())
            ->delete('https://www.googleapis.com/calendar/v3/calendars/'.$this->calendarId().'/events/'.$providerMeetingId);
    }

    protected function token(): string
    {
        return Cache::remember('google_meet:token:'.md5($this->cacheFingerprint()), 3000, function () {
            if ($refreshToken = config('eduverse.meetings.google_meet.refresh_token')) {
                $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('eduverse.meetings.google_meet.client_id'),
                    'client_secret' => config('eduverse.meetings.google_meet.client_secret'),
                    'refresh_token' => $refreshToken,
                    'grant_type' => 'refresh_token',
                ]);

                if ($response->failed() || ! $response->json('access_token')) {
                    throw new RuntimeException('Google token refresh failed: '.$response->body());
                }

                return (string) $response->json('access_token');
            }

            $credentials = $this->serviceAccount();

            $now = time();
            $claims = [
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/calendar.events',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ];

            if ($subject = config('eduverse.meetings.google_meet.impersonate')) {
                $claims['sub'] = $subject;
            }

            $jwt = $this->signJwt($claims, (string) $credentials['private_key']);

            $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if ($response->failed() || ! $response->json('access_token')) {
                throw new RuntimeException('Google service account token failed: '.$response->body());
            }

            return (string) $response->json('access_token');
        });
    }

    protected function signJwt(array $claims, string $privateKey): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $segments = [
            $this->base64url(json_encode($header)),
            $this->base64url(json_encode($claims)),
        ];
        $signingInput = implode('.', $segments);

        if (! openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the Google service account JWT.');
        }

        $segments[] = $this->base64url($signature);

        return implode('.', $segments);
    }

    protected function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    protected function serviceAccount(): array
    {
        $path = $this->credentialsPath();

        if (! $path || ! is_file($path)) {
            throw new RuntimeException('Google service account credentials file is missing.');
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            throw new RuntimeException('Google service account credentials are invalid.');
        }

        return $decoded;
    }

    protected function credentialsPath(): ?string
    {
        $path = config('eduverse.meetings.google_meet.credentials_path');

        return $path ? (string) $path : null;
    }

    protected function calendarId(): string
    {
        return (string) config('eduverse.meetings.google_meet.calendar_id', 'primary');
    }

    protected function cacheFingerprint(): string
    {
        return (string) ($this->credentialsPath() ?? config('eduverse.meetings.google_meet.refresh_token'));
    }

    protected function toDateTime(\DateTimeInterface|string $value): \DateTimeImmutable
    {
        return $value instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($value)
            : new \DateTimeImmutable((string) $value);
    }

    protected function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new MeetingNotConfiguredException($this->key());
        }
    }
}
