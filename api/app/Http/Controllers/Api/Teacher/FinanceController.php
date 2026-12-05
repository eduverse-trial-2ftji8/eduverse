<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\TeacherBalance;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    public function __construct(protected PaymentService $payments) {}

    public function invoices(Request $request)
    {
        $query = Invoice::with('student:id,name,email');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->orderByDesc('id')->paginate(25));
    }

    public function storeInvoice(Request $request)
    {
        $data = $request->validate([
            'student_user_id' => ['required', 'exists:users,id'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'due_at' => ['nullable', 'date'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);

        if (! empty($data['coupon_code'])) {
            $coupon = \App\Models\Coupon::where('code', strtoupper($data['coupon_code']))->first();

            if (! $coupon || ! $coupon->is_active) {
                return response()->json(['message' => 'Coupon is not valid.', 'code' => 'invalid_coupon'], 422);
            }

            if ($coupon->expires_at && $coupon->expires_at->isPast()) {
                return response()->json(['message' => 'Coupon has expired.', 'code' => 'coupon_expired'], 422);
            }

            if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
                return response()->json(['message' => 'Coupon usage limit reached.', 'code' => 'coupon_exhausted'], 422);
            }

            $discount = $coupon->type === 'percent'
                ? round((float) $data['subtotal'] * (float) $coupon->value / 100, 2)
                : (float) $coupon->value;

            $data['discount'] = min((float) $data['subtotal'], round($discount, 2));
            $data['meta'] = array_merge($data['meta'] ?? [], ['coupon_code' => $coupon->code]);
        }

        $invoice = $this->payments->createInvoice($data);

        if (! empty($coupon ?? null)) {
            $coupon->increment('used_count');
            \Illuminate\Support\Facades\DB::table('coupon_redemptions')->insert([
                'coupon_id' => $coupon->id,
                'user_id' => $data['student_user_id'],
                'invoice_id' => $invoice->id,
                'created_at' => now(),
            ]);
        }

        $student = \App\Models\User::find($data['student_user_id']);

        if ($student) {
            try {
                app(\App\Services\Mail\NotificationMailer::class)->invoiceIssued($invoice, $student);
            } catch (\Throwable $exception) {
                report($exception);
            }

            try {
                app(\App\Services\Messaging\NotificationMessenger::class)->invoiceIssued($invoice, $student);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return response()->json(['invoice' => $invoice], 201);
    }

    public function summary()
    {
        $balance = TeacherBalance::first();
        $entries = LedgerEntry::orderByDesc('id')->limit(20)->get();

        return response()->json([
            'balance' => [
                'available' => (float) ($balance?->available ?? 0),
                'pending' => (float) ($balance?->pending ?? 0),
                'currency' => $balance?->currency ?? 'EGP',
            ],
            'recent_ledger' => $entries,
            'reconciliation' => $this->payments->reconcile(),
        ]);
    }
}
