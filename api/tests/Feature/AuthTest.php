<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_can_register_and_receive_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'طالب جديد',
            'email' => 'new@student.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'student',
        ]);

        $response->assertCreated()->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);
        $this->assertDatabaseHas('users', ['email' => 'new@student.test']);
    }

    public function test_login_rejects_a_wrong_password(): void
    {
        $this->makeUser('Ahmed', 'ahmed@test.test');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ahmed@test.test',
            'password' => 'wrong-password',
        ])->assertStatus(422);

        $this->assertDatabaseHas('login_histories', ['email' => 'ahmed@test.test', 'successful' => false]);
    }

    public function test_login_returns_the_tenant_list_for_a_teacher(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy-a', 'Academy A', 'owner-a@test.test');

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertOk();

        $response->assertJsonPath('tenants.0.id', $tenant->id);
        $response->assertJsonPath('tenants.0.role', 'teacher_owner');
    }

    public function test_a_suspended_account_cannot_log_in(): void
    {
        $user = $this->makeUser('Suspended', 'suspended@test.test');
        $user->update(['status' => 'suspended']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'suspended@test.test',
            'password' => 'password',
        ])->assertStatus(403)->assertJsonPath('code', 'account_suspended');
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_password_change_revokes_existing_tokens(): void
    {
        $user = $this->makeUser('Owner', 'owner@test.test');
        $user->createToken('api');

        $this->actingAs($user)->postJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_public_site_exposes_only_published_courses(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy-public', 'Public Academy', 'public-owner@test.test');

        \App\Support\TenantContext::runAs($tenant->id, function () use ($tenant) {
            \App\Models\Course::create([
                'tenant_id' => $tenant->id,
                'title' => 'Published course',
                'slug' => 'published-course',
                'price' => 100,
                'status' => 'published',
                'published_at' => now(),
            ]);
            \App\Models\Course::create([
                'tenant_id' => $tenant->id,
                'title' => 'Draft course',
                'slug' => 'draft-course',
                'price' => 100,
                'status' => 'draft',
            ]);
        });

        $response = $this->getJson('/api/v1/public/academy-public')->assertOk();

        $this->assertCount(1, $response->json('courses'));
        $this->assertSame('Published course', $response->json('courses.0.title'));
    }
}
