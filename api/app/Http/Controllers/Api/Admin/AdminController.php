<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PlatformAuditLog;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Student;
use App\Models\SubscriptionPlan;
use App\Models\TeacherProfile;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function overview()
    {
        $tenants = Tenant::query();

        $gross = (float) Invoice::withoutGlobalScopes()->where('status', 'paid')->sum('total');
        $commission = (float) \App\Models\LedgerEntry::withoutGlobalScopes()->where('entry_type', 'commission')->sum('debit');

        return response()->json([
            'teachers' => [
                'total' => (clone $tenants)->count(),
                'active' => (clone $tenants)->where('status', 'active')->count(),
                'suspended' => (clone $tenants)->where('status', 'suspended')->count(),
            ],
            'students' => [
                'total' => User::whereHas('roles', fn ($q) => $q->where('name', 'student'))->count(),
                'memberships_active' => TenantMembership::where('status', 'active')->where('role', 'student')->count(),
            ],
            'courses' => \App\Models\Course::withoutGlobalScopes()->count(),
            'enrollments' => \App\Models\CourseEnrollment::withoutGlobalScopes()->count(),
            'subscriptions' => [
                'active' => TenantSubscription::whereIn('status', ['active', 'trialing'])->count(),
                'trialing' => TenantSubscription::where('status', 'trialing')->count(),
            ],
            'finance' => [
                'gross_volume' => $gross,
                'platform_revenue' => $commission,
                'teacher_payables' => (float) \App\Models\TeacherBalance::sum('available'),
                'failed_payments' => Payment::withoutGlobalScopes()->where('status', 'failed')->count(),
                'currency' => config('eduverse.platform.currency'),
            ],
            'health' => [
                'database' => 'ok',
                'queue' => config('queue.default'),
                'pending_jobs' => DB::table('jobs')->count(),
            ],
        ]);
    }

    public function teachers(Request $request)
    {
        $query = Tenant::query()->with('subscription.plan');

        if ($search = $request->query('search')) {
            $query->where(fn ($q) => $q->where('name', 'ilike', "%{$search}%")->orWhere('slug', 'ilike', "%{$search}%"));
        }

        return response()->json($query->orderByDesc('id')->paginate(25));
    }

    public function storeTeacher(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'tenant_name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:80', 'alpha_dash', 'unique:tenants,slug'],
            'plan_code' => ['nullable', 'string', 'exists:subscription_plans,code'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $result = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'email_verified_at' => now(),
            ]);

            $ownerRole = Role::firstOrCreate(
                ['name' => 'teacher_owner', 'scope' => 'tenant'],
                ['label_en' => 'Teacher Owner', 'label_ar' => 'صاحب المنصة التعليمية', 'is_system' => true]
            );

            $slug = $data['slug'] ?? Str::slug($data['tenant_name']).'-'.Str::lower(Str::random(4));

            $tenant = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'slug' => $slug,
                'name' => $data['tenant_name'],
                'display_name' => $data['tenant_name'],
                'owner_id' => $user->id,
                'status' => 'active',
                'email' => $data['email'],
            ]);

            TeacherProfile::create(['user_id' => $user->id]);
            TenantMembership::create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'role' => 'teacher_owner',
                'status' => 'active',
                'joined_at' => now(),
            ]);
            $user->roles()->attach($ownerRole->id, ['tenant_id' => $tenant->id]);

            $plan = SubscriptionPlan::where('code', $data['plan_code'] ?? 'starter')->first()
                ?? SubscriptionPlan::orderBy('sort_order')->first();

            if ($plan) {
                TenantSubscription::create([
                    'tenant_id' => $tenant->id,
                    'plan_id' => $plan->id,
                    'status' => $plan->trial_days > 0 ? 'trialing' : 'active',
                    'billing_cycle' => 'monthly',
                    'price' => $plan->price_monthly,
                    'currency' => $plan->currency,
                    'starts_at' => now(),
                    'trial_ends_at' => $plan->trial_days > 0 ? now()->addDays($plan->trial_days) : null,
                    'ends_at' => now()->addMonth(),
                ]);
            }

            if (! empty($data['commission_rate'])) {
                \App\Models\Commission::create(['tenant_id' => $tenant->id, 'rate' => $data['commission_rate']]);
            }

            return [$user, $tenant];
        });

        [$user, $tenant] = $result;

        $this->audit->log('teacher.created', $tenant, [], ['slug' => $tenant->slug], $request);

        return response()->json([
            'tenant' => $tenant,
            'owner' => $user->only(['id', 'name', 'email']),
            'site_url' => url('/api/v1/public/'.$tenant->slug),
        ], 201);
    }

    public function showTeacher(Tenant $tenant)
    {
        $tenant->load('subscription.plan');

        $usage = TenantContext::runAs($tenant->id, fn () => [
            'students' => Student::count(),
            'courses' => \App\Models\Course::count(),
            'staff' => TenantMembership::where('tenant_id', $tenant->id)->whereIn('role', ['teacher_admin', 'instructor', 'teacher_assistant'])->count(),
        ]);

        return response()->json([
            'tenant' => $tenant,
            'owner' => $tenant->owner?->only(['id', 'name', 'email', 'status']),
            'usage' => $usage,
            'limits' => $tenant->subscription?->plan?->limits ?? [],
        ]);
    }

    public function updateTeacher(Request $request, Tenant $tenant)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'email' => ['sometimes', 'nullable', 'email'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'status' => ['sometimes', 'in:active,suspended,pending'],
            'settings' => ['sometimes', 'array'],
        ]);

        $before = $tenant->only(array_keys($data));
        $tenant->update($data);
        $this->audit->log('teacher.updated', $tenant, $before, $tenant->only(array_keys($data)), $request);

        return response()->json(['tenant' => $tenant->fresh()]);
    }

    public function suspend(Request $request, Tenant $tenant)
    {
        $tenant->update(['status' => 'suspended']);
        $this->audit->log('teacher.suspended', $tenant, [], ['status' => 'suspended'], $request);

        return response()->json(['tenant' => $tenant->fresh()]);
    }

    public function restore(Request $request, Tenant $tenant)
    {
        $tenant->update(['status' => 'active']);
        $this->audit->log('teacher.restored', $tenant, [], ['status' => 'active'], $request);

        return response()->json(['tenant' => $tenant->fresh()]);
    }

    public function plans()
    {
        return response()->json(['plans' => SubscriptionPlan::orderBy('sort_order')->get()]);
    }

    public function storePlan(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:subscription_plans,code'],
            'name_en' => ['required', 'string'],
            'name_ar' => ['required', 'string'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'limits' => ['nullable', 'array'],
            'features' => ['nullable', 'array'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $plan = SubscriptionPlan::create($data + ['currency' => config('eduverse.platform.currency')]);
        $this->audit->log('plan.created', $plan, [], $plan->toArray(), $request);

        return response()->json(['plan' => $plan], 201);
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan)
    {
        $data = $request->validate([
            'name_en' => ['sometimes', 'string'],
            'name_ar' => ['sometimes', 'string'],
            'price_monthly' => ['sometimes', 'numeric', 'min:0'],
            'price_yearly' => ['sometimes', 'numeric', 'min:0'],
            'trial_days' => ['sometimes', 'integer', 'min:0'],
            'limits' => ['sometimes', 'array'],
            'features' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $before = $plan->toArray();
        $plan->update($data);
        $this->audit->log('plan.updated', $plan, $before, $plan->toArray(), $request);

        return response()->json(['plan' => $plan->fresh()]);
    }

    public function subscribeTenant(Request $request, Tenant $tenant)
    {
        $data = $request->validate([
            'plan_code' => ['required', 'exists:subscription_plans,code'],
            'billing_cycle' => ['required', 'in:monthly,yearly'],
        ]);

        $plan = SubscriptionPlan::where('code', $data['plan_code'])->firstOrFail();
        $price = $data['billing_cycle'] === 'yearly' ? $plan->price_yearly : $plan->price_monthly;

        $subscription = TenantSubscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'billing_cycle' => $data['billing_cycle'],
            'price' => $price,
            'currency' => $plan->currency,
            'starts_at' => now(),
            'ends_at' => $data['billing_cycle'] === 'yearly' ? now()->addYear() : now()->addMonth(),
        ]);

        $this->audit->log('subscription.created', $tenant, [], ['plan' => $plan->code, 'cycle' => $data['billing_cycle']], $request);

        return response()->json(['subscription' => $subscription->load('plan')], 201);
    }

    public function settings()
    {
        $settings = PlatformSetting::all()->mapWithKeys(fn ($s) => [
            $s->key => $s->is_secret ? '********' : $s->value,
        ]);

        return response()->json(['settings' => $settings]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate(['settings' => ['required', 'array']]);

        foreach ($data['settings'] as $key => $value) {
            $setting = PlatformSetting::firstOrNew(['key' => $key]);
            $setting->value = $value;
            $setting->group = $setting->group ?: 'general';
            $setting->save();
        }

        $this->audit->log('settings.updated', null, [], ['keys' => array_keys($data['settings'])], $request);

        return response()->json(['status' => 'saved']);
    }

    public function audit(Request $request)
    {
        $query = PlatformAuditLog::query()->with('actor:id,name');

        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }
        if ($tenantId = $request->query('tenant_id')) {
            $query->where('tenant_id', $tenantId);
        }

        return response()->json($query->orderByDesc('id')->paginate(50));
    }

    public function financeOverview()
    {
        return response()->json([
            'invoices' => [
                'unpaid' => Invoice::withoutGlobalScopes()->where('status', 'unpaid')->count(),
                'paid' => Invoice::withoutGlobalScopes()->where('status', 'paid')->count(),
                'total_paid' => (float) Invoice::withoutGlobalScopes()->where('status', 'paid')->sum('total'),
            ],
            'payments_by_provider' => Payment::withoutGlobalScopes()
                ->select('provider', DB::raw('count(*) as count'), DB::raw('sum(amount) as total'))
                ->groupBy('provider')->get(),
            'ledger' => \App\Models\LedgerEntry::withoutGlobalScopes()
                ->select('entry_type', DB::raw('sum(debit) as debit'), DB::raw('sum(credit) as credit'))
                ->groupBy('entry_type')->get(),
        ]);
    }
}
