<?php

namespace App\Services\Meetings;

interface MeetingProvider
{
    public function key(): string;

    public function isConfigured(): bool;

    /**
     * @param  array{topic:string, starts_at:\DateTimeInterface|string, duration_minutes:int, timezone:string, agenda?:string}  $data
     */
    public function create(array $data): MeetingResult;

    public function update(string $providerMeetingId, array $data): MeetingResult;

    public function cancel(string $providerMeetingId): void;
}
