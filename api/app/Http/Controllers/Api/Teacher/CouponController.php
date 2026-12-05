<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function index(Request $request)
    {
        $query = Coupon::query()->orderByDesc('id');

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        return response()->json($query->paginate(25));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('coupons', 'code')->where('tenant_id', \App\Support\TenantContext::id())],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($data['type'] === 'percent' && (float) $data['value'] > 100) {
            return response()->json(['message' => 'A percentage coupon cannot exceed 100.', 'code' => 'invalid_value'], 422);
        }

        $coupon = Coupon::create([
            'code' => strtoupper($data['code']),
            'type' => $data['type'],
            'value' => $data['value'],
            'max_uses' => $data['max_uses'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->audit->log('coupon.created', $coupon, [], $coupon->toArray(), $request);

        return response()->json(['coupon' => $coupon], 201);
    }

    public function update(Request $request, Coupon $coupon)
    {
        $data = $request->validate([
            'value' => ['sometimes', 'numeric', 'min:0'],
            'max_uses' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $coupon->update($data);

        return response()->json(['coupon' => $coupon->fresh()]);
    }

    public function destroy(Request $request, Coupon $coupon)
    {
        $coupon->update(['is_active' => false]);
        $this->audit->log('coupon.disabled', $coupon, [], ['is_active' => false], $request);

        return response()->json(['coupon' => $coupon->fresh()]);
    }
}
