<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Twilio Programmable SMS. Keys: TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN,
 * TWILIO_FROM_NUMBER (or EDUVERSE_SMS_FROM).
 */
class TwilioSmsGateway implements SmsGateway
{
    public function key(): string
    {
        return 'twilio';
    }

    public function isConfigured(): bool
    {
        return (bool) (config('eduverse.messaging.sms.twilio.sid')
            && config('eduverse.messaging.sms.twilio.token')
            && $this->from());
    }

    public function send(string $to, string $message): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Twilio is not configured.');
        }

        $sid = (string) config('eduverse.messaging.sms.twilio.sid');

        $response = Http::asForm()
            ->withBasicAuth($sid, (string) config('eduverse.messaging.sms.twilio.token'))
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => $to,
                'From' => $this->from(),
                'Body' => $message,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Twilio rejected the message: '.$response->body());
        }

        return [
            'driver' => 'twilio',
            'sid' => $response->json('sid'),
            'status' => $response->json('status'),
        ];
    }

    protected function from(): ?string
    {
        return config('eduverse.messaging.sms.from') ?: config('eduverse.messaging.sms.twilio.from');
    }
}
