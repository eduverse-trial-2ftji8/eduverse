<?php

namespace Tests\Feature;

use App\Services\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_enables_two_factor_and_logs_in_with_a_code(): void
    {
        $user = $this->makeUser('Sara', 'sara@student.test');
        Sanctum::actingAs($user);

        $setup = $this->postJson('/api/v1/auth/2fa/setup')
            ->assertOk()
            ->json();

        $this->assertStringStartsWith('otpauth://totp/', $setup['otpauth_url']);

        $totp = app(Totp::class);

        $enable = $this->postJson('/api/v1/auth/2fa/enable', [
            'code' => $totp->code($setup['secret']),
        ])->assertOk();

        $recovery = $enable->json('recovery_codes');
        $this->assertCount(8, $recovery);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()->json();

        $this->assertTrue($login['two_factor_required']);
        $this->assertNotEmpty($login['challenge_token']);

        $this->postJson('/api/v1/auth/2fa/verify', [
            'challenge_token' => $login['challenge_token'],
            'code' => '000000',
        ])->assertStatus(422);

        $verified = $this->postJson('/api/v1/auth/2fa/verify', [
            'challenge_token' => $login['challenge_token'],
            'code' => $totp->code($setup['secret']),
        ])->assertOk()->json();

        $this->assertNotEmpty($verified['token']);
        $this->assertSame($user->email, $verified['user']['email']);
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->makeUser('Sara', 'sara@student.test');
        Sanctum::actingAs($user);

        $setup = $this->postJson('/api/v1/auth/2fa/setup')->json();
        $recovery = $this->postJson('/api/v1/auth/2fa/enable', [
            'code' => app(Totp::class)->code($setup['secret']),
        ])->json('recovery_codes');

        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json();

        $this->postJson('/api/v1/auth/2fa/verify', [
            'challenge_token' => $login['challenge_token'],
            'code' => $recovery[0],
        ])->assertOk();

        $second = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json();

        $this->postJson('/api/v1/auth/2fa/verify', [
            'challenge_token' => $second['challenge_token'],
            'code' => $recovery[0],
        ])->assertStatus(422);
    }

    public function test_the_totp_matches_the_rfc6238_reference_vector(): void
    {
        $totp = app(Totp::class);
        $secret = $totp->base32Encode('12345678901234567890');

        // RFC 6238 test vector for T=59s with SHA-1.
        $this->assertSame('287082', $totp->code($secret, 59));
    }
}
