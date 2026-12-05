<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Log;

class LogSmsGateway implements SmsGateway
{
    public function key(): string
    {
        return 'log';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(string $to, string $message): array
    {
        Log::info('sms.sent (log driver)', ['to' => $to, 'message' => $message]);

        return ['driver' => 'log', 'to' => $to, 'status' => 'logged'];
    }
}
