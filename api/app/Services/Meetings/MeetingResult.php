<?php

namespace App\Services\Meetings;

class MeetingResult
{
    public function __construct(
        public readonly string $provider,
        public readonly string $joinUrl,
        public readonly ?string $providerMeetingId = null,
        public readonly ?string $password = null,
        public readonly array $raw = [],
    ) {}

    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'join_url' => $this->joinUrl,
            'provider_meeting_id' => $this->providerMeetingId,
            'password' => $this->password,
        ];
    }
}
