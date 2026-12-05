<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\ParentProfile;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:30'],
            'locale' => ['nullable', 'in:ar,en'],
            'role' => ['nullable', 'in:student,parent'],
        ]);

        $role = $data['role'] ?? 'student';

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'locale' => $data['locale'] ?? 'ar',
        ]);

        $roleModel = Role::firstOrCreate(
            ['name' => $role, 'scope' => 'tenant'],
            ['label_en' => ucfirst($role), 'label_ar' => $role === 'parent' ? 'ولي أمر' : 'طالب']
        );
        $user->roles()->attach($roleModel->id, ['tenant_id' => null]);

        if ($role === 'parent') {
            ParentProfile::create(['user_id' => $user->id, 'phone' => $data['phone'] ?? null]);
        }

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'locale']),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            LoginHistory::create([
                'email' => $data['email'],
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'successful' => false,
            ]);

            throw ValidationException::withMessages(['email' => ['بيانات الدخول غير صحيحة. / Invalid credentials.']]);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'Account suspended.', 'code' => 'account_suspended'], 403);
        }

        $mfa = \App\Models\UserMfa::where('user_id', $user->id)->where('enabled', true)->first();

        if ($mfa) {
            $challenge = Str::random(48);
            \Illuminate\Support\Facades\Cache::put('2fa:challenge:'.$challenge, $user->id, now()->addMinutes(5));

            return response()->json([
                'two_factor_required' => true,
                'challenge_token' => $challenge,
                'message' => 'Enter the 6 digit code from your authenticator app.',
            ]);
        }

        LoginHistory::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'successful' => true,
        ]);

        UserSession::create([
            'user_id' => $user->id,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'last_activity_at' => now(),
        ]);

        $token = $user->createToken($data['device_name'] ?? 'api')->plainTextToken;

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'locale', 'is_platform_staff']),
            'token' => $token,
            'tenants' => $this->tenantList($user),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['status' => 'logged_out']);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        $mfa = \App\Models\UserMfa::where('user_id', $user->id)->where('enabled', true)->first();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'phone', 'locale', 'is_platform_staff', 'preferences']),
            'two_factor_enabled' => (bool) $mfa,
            'roles' => $user->roleNames(),
            'tenants' => $this->tenantList($user),
        ]);
    }

    public function tenants(Request $request)
    {
        return response()->json(['tenants' => $this->tenantList($request->user())]);
    }

    public function tenantList(User $user): array
    {
        return $user->memberships()
            ->where('status', 'active')
            ->get()
            ->map(function (TenantMembership $m) {
                $tenant = Tenant::find($m->tenant_id);

                return [
                    'id' => $m->tenant_id,
                    'slug' => $tenant?->slug,
                    'name' => $tenant?->name,
                    'role' => $m->role,
                    'status' => $m->status,
                ];
            })->values()->all();
    }

    public function acceptInvitation(Request $request, string $token)
    {
        $invitation = \App\Models\Invitation::where('token', $token)->firstOrFail();

        if ($invitation->accepted_at || ($invitation->expires_at && $invitation->expires_at->isPast())) {
            return response()->json(['message' => 'Invitation expired.', 'code' => 'invitation_expired'], 410);
        }

        $user = $request->user();

        if ($user->email !== $invitation->email) {
            return response()->json(['message' => 'Invitation is for another email.', 'code' => 'invitation_mismatch'], 403);
        }

        TenantMembership::updateOrCreate(
            ['tenant_id' => $invitation->tenant_id, 'user_id' => $user->id],
            ['role' => $invitation->role, 'status' => 'active', 'joined_at' => now()]
        );

        $invitation->update(['accepted_at' => now()]);

        return response()->json(['status' => 'joined', 'tenant_id' => $invitation->tenant_id]);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['كلمة المرور الحالية غير صحيحة.']]);
        }

        $user->update(['password' => $data['password']]);
        $user->tokens()->delete();

        return response()->json(['status' => 'password_changed', 'note' => 'All sessions were signed out.']);
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'locale' => ['sometimes', 'in:ar,en'],
            'preferences' => ['sometimes', 'array'],
        ]);

        $request->user()->update($data);

        return response()->json(['user' => $request->user()->fresh()->only(['id', 'name', 'phone', 'locale', 'preferences'])]);
    }

    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', $data['email'])->first();

        // Always answer the same way so the endpoint cannot be used to probe accounts.
        if ($user) {
            $token = Str::random(64);
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                ['token' => Hash::make($token), 'created_at' => now()]
            );

            try {
                app(\App\Services\Mail\NotificationMailer::class)->passwordReset($user, $token);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return response()->json(['status' => 'if_account_exists_email_sent']);
    }
}
