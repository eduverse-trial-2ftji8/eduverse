<?php

namespace App\Services\Messaging;

class WhatsAppManager
{
    public function driver(): WhatsAppGateway
    {
        return match ((string) config('eduverse.messaging.whatsapp.driver', 'log')) {
            'cloud' => app(CloudWhatsAppGateway::class),
            default => app(LogWhatsAppGateway::class),
        };
    }
}
