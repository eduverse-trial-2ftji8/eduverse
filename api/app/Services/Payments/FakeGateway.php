<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Sandbox gateway for tests and the local demo. Behaves like a hosted
 * provider: checkout returns a signed redirect URL and the "provider" posts a
 * signed webhook back. Refuses to run when APP_ENV=production.
 */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function createCheckout(Invoice $invoice, array $options = []): array
    {
        if (app()->environment('production')) {
            throw new GatewayNotConfiguredException('Sandbox gateway is disabled in production.');
        }

        $ref = 'fake_'.bin2hex(random_bytes(8));

        return [
            'provider_ref' => $ref,
            'redirect_url' => url('/api/v1/payments/sandbox/'.$ref.'/complete'),
            'status' => 'pending',
        ];
    }

    public function verifyWebhook(Request $request): ?array
    {
        $payload = $request->all();
        $signature = (string) $request->header('X-Sandbox-Signature', '');
        $expected = hash_hmac('sha256', json_encode($payload['data'] ?? []), (string) config('app.key'));

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $data = $payload['data'] ?? [];

        if (empty($data['event_id']) || empty($data['provider_ref'])) {
            return null;
        }

        return [
            'event_id' => (string) $data['event_id'],
            'provider_ref' => (string) $data['provider_ref'],
            'amount' => (float) ($data['amount'] ?? 0),
            'currency' => (string) ($data['currency'] ?? 'EGP'),
            'status' => (string) ($data['status'] ?? 'failed'),
            'raw' => $payload,
        ];
    }

    public function refund(Payment $payment, float $amount): array
    {
        return ['status' => 'refunded', 'provider_ref' => 'fake_refund_'.bin2hex(random_bytes(6))];
    }

    public static function signedPayload(string $providerRef, float $amount, string $currency, string $status, ?string $eventId = null): array
    {
        $data = [
            'event_id' => $eventId ?? 'evt_'.bin2hex(random_bytes(8)),
            'provider_ref' => $providerRef,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
        ];

        return [
            'data' => $data,
            'signature' => hash_hmac('sha256', json_encode($data), (string) config('app.key')),
        ];
    }
}
