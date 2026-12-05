<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Log;

class LogWhatsAppGateway implements WhatsAppGateway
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
        Log::info('whatsapp.sent (log driver)', ['to' => $to, 'message' => $message]);

        return ['driver' => 'log', 'to' => $to, 'status' => 'logged'];
    }
}
