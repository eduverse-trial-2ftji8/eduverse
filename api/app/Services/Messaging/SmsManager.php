<?php

namespace App\Services\Messaging;

class SmsManager
{
    public function driver(): SmsGateway
    {
        return match ((string) config('eduverse.messaging.sms.driver', 'log')) {
            'twilio' => app(TwilioSmsGateway::class),
            default => app(LogSmsGateway::class),
        };
    }
}
