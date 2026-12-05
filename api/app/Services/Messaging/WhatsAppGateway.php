<?php

namespace App\Services\Messaging;

interface WhatsAppGateway
{
    public function key(): string;

    public function isConfigured(): bool;

    public function send(string $to, string $message): array;
}
