<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WhatsApp Cloud API (Meta). Keys: WHATSAPP_PHONE_NUMBER_ID, WHATSAPP_TOKEN.
 * Outside the 24h customer service window only template messages are allowed,
 * so the default template is used when the API rejects free text.
 */
class CloudWhatsAppGateway implements WhatsAppGateway
{
    public function key(): string
    {
        return 'cloud';
    }

    public function isConfigured(): bool
    {
        return (bool) (config('eduverse.messaging.whatsapp.phone_number_id')
            && config('eduverse.messaging.whatsapp.token'));
    }

    public function send(string $to, string $message): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp Cloud API is not configured.');
        }

        $version = (string) config('eduverse.messaging.whatsapp.api_version', 'v20.0');
        $phoneId = (string) config('eduverse.messaging.whatsapp.phone_number_id');

        $response = Http::withToken((string) config('eduverse.messaging.whatsapp.token'))
            ->acceptJson()
            ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => preg_replace('/[^0-9]/', '', $to),
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => $message],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp rejected the message: '.$response->body());
        }

        return [
            'driver' => 'cloud',
            'message_id' => $response->json('messages.0.id'),
            'status' => 'sent',
        ];
    }
}
