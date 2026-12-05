<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class PaymentController extends Controller
{
    public function __construct(
        protected PaymentService $payments,
        protected GatewayManager $gateways,
    ) {}

    public function providers()
    {
        return response()->json([
            'providers' => $this->gateways->available(),
            'default' => config('eduverse.payments.default'),
        ]);
    }

    public function webhook(Request $request, string $provider)
    {
        $result = $this->payments->handleWebhook($provider, $request);

        return response()->json(['status' => $result['status']], $result['http']);
    }

    /**
     * Development helper: behaves like the payer finishing the hosted page and
     * the provider calling our webhook. Disabled in production.
     */
    public function sandboxComplete(Request $request, string $ref)
    {
        abort_if(app()->environment('production'), 404);

        $payment = Payment::withoutGlobalScopes()->where('provider_ref', $ref)->firstOrFail();
        $status = $request->query('status', 'paid') === 'paid' ? 'paid' : 'failed';
        $payload = FakeGateway::signedPayload($ref, (float) $payment->amount, $payment->currency, $status);

        $sandboxRequest = Request::create('/api/v1/payments/webhook/fake', 'POST', ['data' => $payload['data']]);
        $sandboxRequest->headers->set('X-Sandbox-Signature', $payload['signature']);

        $result = $this->payments->handleWebhook('fake', $sandboxRequest);

        return response()->json([
            'sandbox' => true,
            'provider_response' => ['status' => $result['status']],
            'payment' => $payment->fresh()->only(['id', 'status', 'amount', 'currency']),
        ], $result['http']);
    }

    public function refund(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ((float) $data['amount'] > (float) $payment->amount) {
            return response()->json(['message' => 'Refund exceeds the payment amount.', 'code' => 'refund_too_large'], 422);
        }

        return response()->json($this->payments->refund($payment, (float) $data['amount'], $data['reason'] ?? null));
    }

    public function invoiceStatus(Invoice $invoice)
    {
        return response()->json([
            'invoice' => $invoice->only(['id', 'number', 'total', 'currency', 'status', 'paid_at']),
            'payments' => $invoice->payments()->get(['id', 'provider', 'status', 'amount', 'paid_at']),
        ]);
    }
}
