<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Paymob Accept adapter: authenticate -> order -> payment key -> iframe.
 * The webhook is the only place a payment becomes "paid"; HMAC-SHA512 is
 * verified over the documented fields. Without credentials every call throws
 * GatewayNotConfiguredException instead of pretending to work.
 */
class PaymobGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'paymob';
    }

    protected function config(string $key): string
    {
        $value = (string) config('eduverse.payments.providers.paymob.'.$key);

        if ($value === '') {
            throw new GatewayNotConfiguredException('Paymob is not configured: missing '.$key);
        }

        return $value;
    }

    public function createCheckout(Invoice $invoice, array $options = []): array
    {
        $auth = Http::post('https://accept.paymob.com/api/auth/tokens', [
            'api_key' => $this->config('api_key'),
        ])->throw()->json('token');

        $cents = (int) round(((float) $invoice->total) * 100);

        $order = Http::post('https://accept.paymob.com/api/ecommerce/orders', [
            'auth_token' => $auth,
            'delivery_needed' => false,
            'amount_cents' => $cents,
            'currency' => $invoice->currency,
            'merchant_order_id' => $invoice->number,
            'items' => [],
        ])->throw()->json();

        $key = Http::post('https://accept.paymob.com/api/acceptance/payment_keys', [
            'auth_token' => $auth,
            'amount_cents' => $cents,
            'expiration' => 3600,
            'order_id' => $order['id'],
            'billing_data' => [
                'first_name' => 'EDUVERSE',
                'last_name' => 'Student',
                'email' => $invoice->student?->email ?? 'student@example.com',
                'phone_number' => $invoice->student?->phone ?? '+201000000000',
                'country' => 'EG',
                'city' => 'Cairo',
                'street' => 'NA',
                'building' => 'NA',
                'floor' => 'NA',
                'apartment' => 'NA',
                'state' => 'NA',
            ],
            'currency' => $invoice->currency,
            'integration_id' => (int) $this->config('integration_id'),
        ])->throw()->json('token');

        return [
            'provider_ref' => (string) $order['id'],
            'redirect_url' => 'https://accept.paymob.com/api/acceptance/iframes/'.$this->config('iframe_id').'?payment_token='.$key,
            'status' => 'pending',
        ];
    }

    public function verifyWebhook(Request $request): ?array
    {
        $obj = $request->input('obj', []);
        $hmac = (string) $request->query('hmac', '');

        if (! is_array($obj) || $hmac === '') {
            return null;
        }

        $fields = [
            'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
            'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
            'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
            'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
        ];

        $concatenated = '';
        foreach ($fields as $field) {
            $value = data_get($obj, $field);
            $concatenated .= is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        $expected = hash_hmac('sha512', $concatenated, $this->config('hmac_secret'));

        if (! hash_equals($expected, $hmac)) {
            return null;
        }

        return [
            'event_id' => 'paymob_'.($obj['id'] ?? ''),
            'provider_ref' => (string) data_get($obj, 'order.id'),
            'amount' => ((float) ($obj['amount_cents'] ?? 0)) / 100,
            'currency' => (string) ($obj['currency'] ?? 'EGP'),
            'status' => ! empty($obj['success']) ? 'paid' : 'failed',
            'raw' => $obj,
        ];
    }

    public function refund(Payment $payment, float $amount): array
    {
        $auth = Http::post('https://accept.paymob.com/api/auth/tokens', [
            'api_key' => $this->config('api_key'),
        ])->throw()->json('token');

        $response = Http::post('https://accept.paymob.com/api/acceptance/void_refund/refund', [
            'auth_token' => $auth,
            'transaction_id' => $payment->provider_ref,
            'amount_cents' => (int) round($amount * 100),
        ])->throw()->json();

        return ['status' => 'refunded', 'provider_ref' => (string) ($response['id'] ?? '')];
    }
}
