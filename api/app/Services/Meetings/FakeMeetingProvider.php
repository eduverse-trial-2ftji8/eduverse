<?php

namespace App\Services\Meetings;

use Illuminate\Support\Str;

/**
 * Deterministic provider used by the sandbox and by the test suite. It keeps
 * the platform usable end to end before Zoom or Google credentials exist.
 */
class FakeMeetingProvider implements MeetingProvider
{
    public function key(): string
    {
        return 'sandbox';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function create(array $data): MeetingResult
    {
        $id = (string) Str::uuid();

        return new MeetingResult(
            provider: $this->key(),
            joinUrl: rtrim((string) config('app.url'), '/').'/meetings/sandbox/'.$id,
            providerMeetingId: $id,
            password: null,
            raw: ['sandbox' => true, 'topic' => $data['topic'] ?? null],
        );
    }

    public function update(string $providerMeetingId, array $data): MeetingResult
    {
        return new MeetingResult(
            provider: $this->key(),
            joinUrl: rtrim((string) config('app.url'), '/').'/meetings/sandbox/'.$providerMeetingId,
            providerMeetingId: $providerMeetingId,
        );
    }

    public function cancel(string $providerMeetingId): void
    {
        // Nothing to release in the sandbox.
    }
}
