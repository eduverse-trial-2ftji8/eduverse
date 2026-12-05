<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Fawry adapter. Fawry's signature differs per product (FawryPay, MyFawry,
 * cards) and must be confirmed against the merchant agreement before going
 * live; this implements the FawryPay charge signature documented for
 * merchantCode + merchantRefNum + customerProfileId + amount + securityKey.
 */
class FawryGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fawry';
    }

    protected function config(string $key): string
    {
        $value = (string) config('eduverse.payments.providers.fawry.'.$key);

        if ($value === '') {
            throw new GatewayNotConfiguredException('Fawry is not configured: missing '.$key);
        }

        return $value;
    }

    public function createCheckout(Invoice $invoice, array $options = []): array
    {
        $merchantRef = $invoice->number;
        $amount = number_format((float) $invoice->total, 2, '.', '');
        $customer = (string) ($invoice->student?->id ?? 'guest');
        $signature = hash('sha256', $this->config('merchant_code').$merchantRef.$customer.$amount.$this->config('security_key'));

        return [
            'provider_ref' => $merchantRef,
            'redirect_url' => null,
            'status' => 'pending',
            'signature' => $signature,
            'note' => 'Send the signed charge request to Fawry; store the reference Fawry returns on the payment.',
        ];
    }

    public function verifyWebhook(Request $request): ?array
    {
        $payload = $request->all();
        $merchantRef = (string) ($payload['merchantRefNumber'] ?? '');
        $amount = (string) ($payload['paymentAmount'] ?? '0');
        $status = (string) ($payload['orderStatus'] ?? '');
        $signature = (string) ($payload['messageSignature'] ?? '');

        if ($merchantRef === '' || $signature === '') {
            return null;
        }

        $expected = hash('sha256', $this->config('merchant_code').$merchantRef.$amount.$this->config('security_key'));

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        return [
            'event_id' => 'fawry_'.$merchantRef.'_'.$status,
            'provider_ref' => $merchantRef,
            'amount' => (float) $amount,
            'currency' => (string) ($payload['currencyCode'] ?? 'EGP'),
            'status' => in_array($status, ['PAID', 'CAPTURED'], true) ? 'paid' : 'failed',
            'raw' => $payload,
        ];
    }

    public function refund(Payment $payment, float $amount): array
    {
        return ['status' => 'pending', 'provider_ref' => null, 'note' => 'Fawry refunds are requested with the original reference.'];
    }
}
