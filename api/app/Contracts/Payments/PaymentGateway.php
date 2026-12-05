<?php

namespace App\Contracts\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function name(): string;

    /**
     * Start a hosted checkout. Returns the provider reference and the URL the
     * payer must be redirected to. Never marks anything as paid.
     *
     * @return array{provider_ref: string, redirect_url: string|null, status: string}
     */
    public function createCheckout(Invoice $invoice, array $options = []): array;

    /**
     * Verify and normalize an incoming webhook. Returns null when the
     * signature or payload is invalid.
     *
     * @return array{event_id: string, provider_ref: string, amount: float, currency: string, status: string, raw: array}|null
     */
    public function verifyWebhook(Request $request): ?array;

    public function refund(Payment $payment, float $amount): array;
}
