<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Student;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_teacher_cannot_open_another_tenants_context(): void
    {
        [$tenantA, $ownerA] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');
        [$tenantB] = $this->makeTenant('tenant-b', 'Tenant B', 'owner-b@isolation.test');

        $this->actingAsTenant($ownerA, $tenantB)
            ->getJson('/api/v1/teacher/dashboard')
            ->assertStatus(403)
            ->assertJsonPath('code', 'tenant_forbidden');
    }

    public function test_student_lists_only_contain_the_active_tenants_rows(): void
    {
        [$tenantA, $ownerA] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');
        [$tenantB, $ownerB] = $this->makeTenant('tenant-b', 'Tenant B', 'owner-b@isolation.test');

        $this->makeStudent($tenantA, 'Student A', 'student-a@isolation.test');
        $this->makeStudent($tenantB, 'Student B', 'student-b@isolation.test');

        $responseA = $this->actingAsTenant($ownerA, $tenantA)->getJson('/api/v1/teacher/students')->assertOk();
        $responseB = $this->actingAsTenant($ownerB, $tenantB)->getJson('/api/v1/teacher/students')->assertOk();

        $this->assertSame(['Student A'], array_column($responseA->json('data'), 'name'));
        $this->assertSame(['Student B'], array_column($responseB->json('data'), 'name'));
    }

    public function test_a_teacher_cannot_read_another_tenants_student_record(): void
    {
        [$tenantA, $ownerA] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');
        [$tenantB] = $this->makeTenant('tenant-b', 'Tenant B', 'owner-b@isolation.test');

        $studentB = TenantContext::runAs($tenantB->id, fn () => Student::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Hidden Student',
            'status' => 'active',
        ]));

        $this->actingAsTenant($ownerA, $tenantA)
            ->getJson('/api/v1/teacher/students/'.$studentB->id)
            ->assertStatus(404);
    }

    public function test_course_records_are_invisible_across_tenants(): void
    {
        [$tenantA, $ownerA] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');
        [$tenantB] = $this->makeTenant('tenant-b', 'Tenant B', 'owner-b@isolation.test');

        $courseB = TenantContext::runAs($tenantB->id, fn () => Course::create([
            'tenant_id' => $tenantB->id,
            'title' => 'Secret Course',
            'slug' => 'secret-course',
            'price' => 100,
            'status' => 'published',
        ]));

        $this->actingAsTenant($ownerA, $tenantA)
            ->getJson('/api/v1/teacher/courses/'.$courseB->id)
            ->assertStatus(404);
    }

    public function test_a_student_cannot_use_teacher_permissions(): void
    {
        [$tenant, $owner] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@isolation.test');

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/teacher/students', ['name' => 'Sneaky'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'permission_denied');
    }

    public function test_tenant_queries_fail_closed_without_a_context(): void
    {
        [$tenant] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');

        TenantContext::runAs($tenant->id, fn () => Student::create([
            'tenant_id' => $tenant->id,
            'name' => 'Scoped Student',
            'status' => 'active',
        ]));

        TenantContext::forget();

        $this->assertSame(0, Student::count(), 'Unscoped tenant query must return nothing.');
    }

    public function test_platform_admin_can_list_all_tenants(): void
    {
        $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');
        $this->makeTenant('tenant-b', 'Tenant B', 'owner-b@isolation.test');

        $admin = $this->makeUser('Platform Admin', 'admin@platform.test', true);
        $role = \App\Models\Role::where('name', 'super_admin')->where('scope', 'platform')->firstOrFail();
        $admin->roles()->attach($role->id, ['tenant_id' => null]);

        $response = $this->actingAs($admin)->getJson('/api/v1/admin/teachers')->assertOk();

        $this->assertCount(2, $response->json('data'));
    }

    public function test_a_teacher_cannot_reach_the_platform_admin_area(): void
    {
        [$tenant, $owner] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@isolation.test');

        $this->actingAs($owner)->getJson('/api/v1/admin/overview')
            ->assertStatus(403)
            ->assertJsonPath('code', 'platform_forbidden');
    }
}
