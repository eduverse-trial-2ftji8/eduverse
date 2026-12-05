<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\User;
use App\Models\UserMfa;
use App\Models\UserSession;
use App\Services\Security\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TwoFactorController extends Controller
{
    public function __construct(protected Totp $totp) {}

    public function status(Request $request)
    {
        $mfa = UserMfa::where('user_id', $request->user()->id)->first();

        return response()->json([
            'enabled' => (bool) $mfa?->enabled,
            'confirmed_at' => $mfa?->confirmed_at?->toIso8601String(),
            'recovery_codes_remaining' => is_array($mfa?->recovery_codes) ? count($mfa->recovery_codes) : 0,
        ]);
    }

    public function setup(Request $request)
    {
        $user = $request->user();
        $secret = $this->totp->generateSecret();

        UserMfa::updateOrCreate(
            ['user_id' => $user->id],
            ['secret' => $secret, 'enabled' => false, 'recovery_codes' => [], 'confirmed_at' => null],
        );

        $issuer = (string) config('eduverse.security.two_factor_issuer', 'EDUVERSE');

        return response()->json([
            'secret' => $secret,
            'otpauth_url' => $this->totp->provisioningUri($secret, $user->email, $issuer),
            'issuer' => $issuer,
            'account' => $user->email,
        ]);
    }

    public function enable(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();
        $mfa = UserMfa::where('user_id', $user->id)->first();

        if (! $mfa) {
            return response()->json(['message' => 'Start the setup first.', 'code' => 'no_pending_setup'], 422);
        }

        if (! $this->totp->verify((string) $mfa->secret, $data['code'], (int) config('eduverse.security.two_factor_window', 1))) {
            return response()->json(['message' => 'The code is not valid.', 'code' => 'invalid_code'], 422);
        }

        $codes = $this->freshRecoveryCodes();

        $mfa->update([
            'enabled' => true,
            'confirmed_at' => now(),
            'recovery_codes' => array_map(fn ($code) => Hash::make($code), $codes),
        ]);

        return response()->json([
            'enabled' => true,
            'recovery_codes' => $codes,
            'note' => 'Store these codes somewhere safe. They are shown once and cannot be retrieved later.',
        ]);
    }

    public function disable(Request $request)
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Password is incorrect.', 'code' => 'invalid_password'], 422);
        }

        $mfa = UserMfa::where('user_id', $user->id)->first();

        if ($mfa && ! empty($data['code']) && ! $this->totp->verify((string) $mfa->secret, $data['code'])) {
            return response()->json(['message' => 'The code is not valid.', 'code' => 'invalid_code'], 422);
        }

        $mfa?->delete();

        return response()->json(['enabled' => false]);
    }

    public function regenerateRecoveryCodes(Request $request)
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Password is incorrect.', 'code' => 'invalid_password'], 422);
        }

        $mfa = UserMfa::where('user_id', $user->id)->where('enabled', true)->first();

        if (! $mfa) {
            return response()->json(['message' => 'Two factor is not enabled.', 'code' => 'not_enabled'], 422);
        }

        $codes = $this->freshRecoveryCodes();
        $mfa->update(['recovery_codes' => array_map(fn ($code) => Hash::make($code), $codes)]);

        return response()->json(['recovery_codes' => $codes]);
    }

    /**
     * Second step of the login flow. The challenge token is issued by
     * /auth/login when the account has 2FA enabled.
     */
    public function verify(Request $request)
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string'],
            'code' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $userId = Cache::pull('2fa:challenge:'.$data['challenge_token']);

        if (! $userId) {
            return response()->json(['message' => 'The challenge expired. Sign in again.', 'code' => 'challenge_expired'], 401);
        }

        $user = User::find($userId);
        $mfa = $user ? UserMfa::where('user_id', $user->id)->where('enabled', true)->first() : null;

        if (! $user || ! $mfa) {
            return response()->json(['message' => 'The challenge is no longer valid.', 'code' => 'challenge_expired'], 401);
        }

        $verified = $this->totp->verify((string) $mfa->secret, $data['code'], (int) config('eduverse.security.two_factor_window', 1))
            || $this->consumeRecoveryCode($mfa, $data['code']);

        if (! $verified) {
            Cache::put('2fa:challenge:'.$data['challenge_token'], $user->id, now()->addMinutes(5));

            LoginHistory::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'successful' => false,
            ]);

            return response()->json(['message' => 'The code is not valid.', 'code' => 'invalid_code'], 422);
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
            'tenants' => app(AuthController::class)->tenantList($user),
        ]);
    }

    protected function consumeRecoveryCode(UserMfa $mfa, string $code): bool
    {
        $hashes = is_array($mfa->recovery_codes) ? $mfa->recovery_codes : [];

        foreach ($hashes as $index => $hash) {
            if (Hash::check($code, $hash)) {
                unset($hashes[$index]);
                $mfa->update(['recovery_codes' => array_values($hashes)]);

                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    protected function freshRecoveryCodes(int $count = 8): array
    {
        return collect(range(1, $count))
            ->map(fn () => Str::upper(Str::random(5)).'-'.Str::upper(Str::random(5)))
            ->all();
    }
}
