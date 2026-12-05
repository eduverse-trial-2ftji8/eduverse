<?php

namespace Tests\Feature;

use App\Services\Messaging\CloudWhatsAppGateway;
use App\Services\Messaging\TwilioSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MessagingGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_twilio_sms_is_sent_through_the_rest_api(): void
    {
        config([
            'eduverse.messaging.sms.driver' => 'twilio',
            'eduverse.messaging.sms.twilio.sid' => 'AC123',
            'eduverse.messaging.sms.twilio.token' => 'token123',
            'eduverse.messaging.sms.twilio.from' => '+15550001111',
        ]);

        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SM123', 'status' => 'queued']),
        ]);

        $result = app(TwilioSmsGateway::class)->send('+201000000000', 'Your invoice is ready');

        $this->assertSame('SM123', $result['sid']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'Accounts/AC123/Messages.json')
            && $request['To'] === '+201000000000'
            && $request['Body'] === 'Your invoice is ready');
    }

    public function test_whatsapp_cloud_api_sends_a_text_message(): void
    {
        config([
            'eduverse.messaging.whatsapp.driver' => 'cloud',
            'eduverse.messaging.whatsapp.phone_number_id' => '123456',
            'eduverse.messaging.whatsapp.token' => 'wa-token',
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TEST']]]),
        ]);

        $result = app(CloudWhatsAppGateway::class)->send('+20 100 000 0000', 'Hello from EDUVERSE');

        $this->assertSame('wamid.TEST', $result['message_id']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com/v20.0/123456/messages')
            && $request['to'] === '201000000000'
            && $request['text']['body'] === 'Hello from EDUVERSE');
    }

    public function test_the_log_driver_is_the_default_so_development_never_calls_a_provider(): void
    {
        $this->assertSame('log', app(\App\Services\Messaging\SmsManager::class)->driver()->key());
        $this->assertSame('log', app(\App\Services\Messaging\WhatsAppManager::class)->driver()->key());
    }
}
