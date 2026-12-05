<?php

namespace App\Services\Payments;

use App\Models\Commission;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Refund;
use App\Models\TeacherBalance;
use App\Notifications\InvoicePaid;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    public function __construct(protected GatewayManager $gateways) {}

    public function createInvoice(array $data): Invoice
    {
        $subtotal = round((float) ($data['subtotal'] ?? $data['total'] ?? 0), 2);
        $discount = round((float) ($data['discount'] ?? 0), 2);
        $tax = round((float) ($data['tax'] ?? 0), 2);

        return Invoice::create([
            'tenant_id' => TenantContext::id(),
            'number' => $data['number'] ?? $this->nextNumber(),
            'student_user_id' => $data['student_user_id'] ?? null,
            'course_id' => $data['course_id'] ?? null,
            'subscription_id' => $data['subscription_id'] ?? null,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'total' => max(0, round($subtotal - $discount + $tax, 2)),
            'currency' => $data['currency'] ?? 'EGP',
            'status' => $data['status'] ?? 'unpaid',
            'due_at' => $data['due_at'] ?? Carbon::now()->addDays(3),
            'issued_at' => Carbon::now(),
            'meta' => $data['meta'] ?? null,
        ]);
    }

    public function nextNumber(): string
    {
        $tenantId = TenantContext::id() ?? 0;
        $count = Invoice::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1;

        return sprintf('INV-%d-%05d', $tenantId, $count);
    }

    public function checkout(Invoice $invoice, ?string $provider = null): array
    {
        if ($invoice->status === 'paid') {
            return ['status' => 'already_paid', 'invoice_id' => $invoice->id];
        }

        $gateway = $this->gateways->driver($provider);
        $result = $gateway->createCheckout($invoice);

        $payment = Payment::create([
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => $gateway->name(),
            'provider_ref' => $result['provider_ref'],
            'amount' => $invoice->total,
            'currency' => $invoice->currency,
            'status' => 'pending',
            'raw' => ['checkout' => $result],
        ]);

        return [
            'status' => 'pending',
            'payment_id' => $payment->id,
            'provider' => $gateway->name(),
            'provider_ref' => $result['provider_ref'],
            'redirect_url' => $result['redirect_url'] ?? null,
        ];
    }

    /**
     * Verify a provider webhook and settle it. Idempotent: the same provider
     * event is processed at most once, and an amount that does not match the
     * invoice is rejected.
     */
    public function handleWebhook(string $provider, Request $request): array
    {
        $gateway = $this->gateways->driver($provider);
        $event = $gateway->verifyWebhook($request);

        if ($event === null) {
            return ['status' => 'invalid_signature', 'http' => 400];
        }

        $record = PaymentEvent::firstOrCreate(
            ['provider' => $provider, 'event_id' => $event['event_id']],
            ['payload' => $event['raw'], 'status' => 'received']
        );

        if (! $record->wasRecentlyCreated) {
            return ['status' => 'duplicate', 'http' => 200];
        }

        $payment = Payment::withoutGlobalScopes()
            ->where('provider', $provider)
            ->where('provider_ref', $event['provider_ref'])
            ->first();

        if (! $payment) {
            $record->update(['status' => 'unknown_reference', 'processed_at' => Carbon::now()]);

            return ['status' => 'unknown_reference', 'http' => 202];
        }

        if (abs(((float) $payment->amount) - (float) $event['amount']) > 0.01) {
            $record->update(['status' => 'amount_mismatch', 'processed_at' => Carbon::now()]);

            return ['status' => 'amount_mismatch', 'http' => 409];
        }

        if ($event['status'] !== 'paid') {
            $payment->update(['status' => 'failed', 'raw' => $event['raw']]);
            $record->update(['status' => 'failed', 'processed_at' => Carbon::now()]);

            return ['status' => 'failed', 'http' => 200];
        }

        DB::transaction(function () use ($payment, $event, $record) {
            $payment->update(['status' => 'paid', 'paid_at' => Carbon::now(), 'raw' => $event['raw']]);
            $this->settleInvoice($payment);
            $record->update(['status' => 'processed', 'processed_at' => Carbon::now()]);
        });

        return ['status' => 'paid', 'http' => 200, 'payment_id' => $payment->id];
    }

    protected function settleInvoice(Payment $payment): void
    {
        $invoice = Invoice::withoutGlobalScopes()->find($payment->invoice_id);

        if (! $invoice || $invoice->status === 'paid') {
            return;
        }

        $invoice->update(['status' => 'paid', 'paid_at' => Carbon::now()]);

        if ($invoice->student_user_id && ($student = \App\Models\User::withoutGlobalScopes()->find($invoice->student_user_id))) {
            try {
                app(\App\Services\Mail\NotificationMailer::class)->paymentReceipt($payment, $invoice, $student);
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('Receipt email failed', ['invoice' => $invoice->id, 'error' => $exception->getMessage()]);
            }
        }

        $gross = (float) $payment->amount;
        $rate = (float) (Commission::withoutGlobalScopes()
            ->where('tenant_id', $payment->tenant_id)
            ->latest('id')
            ->value('rate') ?? config('eduverse.platform.commission_rate', 10));
        $commission = round($gross * $rate / 100, 2);
        $net = round($gross - $commission, 2);

        LedgerEntry::create([
            'tenant_id' => $payment->tenant_id,
            'entry_type' => 'payment',
            'credit' => $gross,
            'currency' => $payment->currency,
            'reference_type' => Payment::class,
            'reference_id' => $payment->id,
            'description' => 'Student payment for invoice '.$invoice->number,
        ]);

        LedgerEntry::create([
            'tenant_id' => $payment->tenant_id,
            'entry_type' => 'commission',
            'debit' => $commission,
            'currency' => $payment->currency,
            'reference_type' => Payment::class,
            'reference_id' => $payment->id,
            'description' => 'Platform commission at '.$rate.'%',
        ]);

        $balance = TeacherBalance::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $payment->tenant_id],
            ['available' => 0, 'pending' => 0, 'currency' => $payment->currency]
        );
        $balance->available = round((float) $balance->available + $net, 2);
        $balance->save();

        if ($invoice->course_id && $invoice->student_user_id) {
            CourseEnrollment::withoutGlobalScopes()->updateOrCreate(
                [
                    'tenant_id' => $payment->tenant_id,
                    'course_id' => $invoice->course_id,
                    'student_user_id' => $invoice->student_user_id,
                ],
                ['status' => 'active', 'enrolled_at' => Carbon::now()]
            );
        }

        if ($invoice->student) {
            try {
                $invoice->student->notify(new InvoicePaid($invoice));
            } catch (\Throwable $e) {
                Log::warning('invoice notification failed', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);
            }
        }
    }

    public function refund(Payment $payment, float $amount, ?string $reason = null): array
    {
        $gateway = $this->gateways->driver($payment->provider);
        $result = $gateway->refund($payment, $amount);

        DB::transaction(function () use ($payment, $amount, $reason, $result) {
            Refund::create([
                'tenant_id' => $payment->tenant_id,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'reason' => $reason,
                'status' => $result['status'] ?? 'pending',
                'provider_ref' => $result['provider_ref'] ?? null,
            ]);

            LedgerEntry::create([
                'tenant_id' => $payment->tenant_id,
                'entry_type' => 'refund',
                'debit' => $amount,
                'currency' => $payment->currency,
                'reference_type' => Payment::class,
                'reference_id' => $payment->id,
                'description' => 'Refund: '.($reason ?? 'no reason given'),
            ]);

            $invoice = Invoice::withoutGlobalScopes()->find($payment->invoice_id);
            $invoice?->update(['status' => 'refunded']);
        });

        return $result;
    }

    public function reconcile(): array
    {
        $tenantId = TenantContext::id();

        $credited = (float) LedgerEntry::where('tenant_id', $tenantId)->where('entry_type', 'payment')->sum('credit');
        $commission = (float) LedgerEntry::where('tenant_id', $tenantId)->where('entry_type', 'commission')->sum('debit');
        $refunded = (float) LedgerEntry::where('tenant_id', $tenantId)->where('entry_type', 'refund')->sum('debit');
        $paidInvoices = (float) Invoice::where('status', 'paid')->sum('total');

        return [
            'ledger_credits' => $credited,
            'commission' => $commission,
            'refunds' => $refunded,
            'paid_invoices' => $paidInvoices,
            'difference' => round($paidInvoices - $credited, 2),
            'balanced' => abs($paidInvoices - $credited) < 0.01,
        ];
    }
}
