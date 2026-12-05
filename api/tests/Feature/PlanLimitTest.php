<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Student;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_free_trial_plan_blocks_the_26th_student(): void
    {
        [$tenant, $owner] = $this->makeTenant('trial-academy', 'Trial Academy', 'owner@limits.test', 'free_trial');

        TenantContext::runAs($tenant->id, function () use ($tenant) {
            for ($i = 1; $i <= 25; $i++) {
                Student::create([
                    'tenant_id' => $tenant->id,
                    'name' => 'Student '.$i,
                    'status' => 'active',
                    'code' => 'S'.$i,
                ]);
            }
        });

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/students', ['name' => 'Student 26'])
            ->assertStatus(402)
            ->assertJsonPath('code', 'plan_limit')
            ->assertJsonPath('limit', 25)
            ->assertJsonPath('current', 25);

        $this->assertSame(25, Student::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_an_enterprise_plan_has_no_student_cap(): void
    {
        [$tenant, $owner] = $this->makeTenant('enterprise', 'Enterprise', 'owner@limits.test', 'enterprise');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/students', ['name' => 'Unlimited Student'])
            ->assertCreated();
    }

    public function test_the_free_trial_plan_blocks_a_fourth_course(): void
    {
        [$tenant, $owner] = $this->makeTenant('trial-academy', 'Trial Academy', 'owner@limits.test', 'free_trial');

        TenantContext::runAs($tenant->id, function () use ($tenant) {
            for ($i = 1; $i <= 3; $i++) {
                Course::create([
                    'tenant_id' => $tenant->id,
                    'title' => 'Course '.$i,
                    'slug' => 'course-'.$i,
                    'status' => 'draft',
                ]);
            }
        });

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses', ['title' => 'Course 4'])
            ->assertStatus(402)
            ->assertJsonPath('resource', 'courses');
    }
}
