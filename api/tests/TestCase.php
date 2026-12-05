<?php

namespace Tests;

use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::forget();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(PlanSeeder::class);
    }

    protected function makeUser(string $name, string $email, bool $staff = false): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'email_verified_at' => now(),
            'is_platform_staff' => $staff,
        ]);
    }

    /**
     * Create a tenant with an owner, an active subscription and the owner role.
     *
     * @return array{0: Tenant, 1: User}
     */
    protected function makeTenant(string $slug, string $name, string $email, string $plan = 'professional'): array
    {
        $owner = $this->makeUser($name.' Owner', $email);

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'slug' => $slug,
            'name' => $name,
            'owner_id' => $owner->id,
            'status' => 'active',
            'currency' => 'EGP',
        ]);

        $planModel = SubscriptionPlan::where('code', $plan)->firstOrFail();

        TenantContext::runAs($tenant->id, function () use ($tenant, $owner, $planModel) {
            TenantSubscription::create([
                'tenant_id' => $tenant->id,
                'plan_id' => $planModel->id,
                'status' => 'active',
                'billing_cycle' => 'monthly',
                'price' => $planModel->price_monthly,
                'currency' => 'EGP',
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
            ]);

            TenantMembership::create([
                'tenant_id' => $tenant->id,
                'user_id' => $owner->id,
                'role' => 'teacher_owner',
                'status' => 'active',
                'joined_at' => now(),
            ]);
        });

        $role = Role::where('name', 'teacher_owner')->where('scope', 'tenant')->firstOrFail();
        $owner->roles()->attach($role->id, ['tenant_id' => $tenant->id]);

        return [$tenant, $owner];
    }

    protected function makeStudent(Tenant $tenant, string $name, string $email): User
    {
        $user = $this->makeUser($name, $email);

        TenantContext::runAs($tenant->id, function () use ($tenant, $user, $name, $email) {
            TenantMembership::create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'role' => 'student',
                'status' => 'active',
                'joined_at' => now(),
            ]);

            \App\Models\Student::create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'name' => $name,
                'email' => $email,
                'status' => 'active',
                'code' => 'STU-'.Str::upper(Str::random(6)),
            ]);
        });

        $role = Role::where('name', 'student')->where('scope', 'tenant')->firstOrFail();
        $user->roles()->attach($role->id, ['tenant_id' => null]);

        return $user;
    }

    protected function actingAsTenant(User $user, Tenant $tenant): static
    {
        Sanctum::actingAs($user);

        return $this->withHeader('X-Tenant', (string) $tenant->id);
    }
}
