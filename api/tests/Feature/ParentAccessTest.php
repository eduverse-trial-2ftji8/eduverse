<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\GuardianRelationship;
use App\Models\Role;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParentAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function makeParent(): \App\Models\User
    {
        $parent = $this->makeUser('Parent', 'parent@family.test');
        $role = Role::where('name', 'parent')->where('scope', 'tenant')->firstOrFail();
        $parent->roles()->attach($role->id, ['tenant_id' => null]);

        return $parent;
    }

    public function test_a_parent_sees_nothing_before_the_child_confirms(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@family.test');
        $child = $this->makeStudent($tenant, 'Child', 'child@family.test');
        $parent = $this->makeParent();

        $response = $this->actingAs($parent)
            ->postJson('/api/v1/parent/children', ['student_email' => 'child@family.test'])
            ->assertCreated();

        $this->assertSame('pending', $response->json('link.status'));

        $this->actingAs($parent)
            ->getJson('/api/v1/parent/children/'.$child->id.'/progress')
            ->assertStatus(403);
    }

    public function test_the_child_can_approve_the_link_and_the_parent_then_reads_progress(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@family.test');
        $child = $this->makeStudent($tenant, 'Child', 'child@family.test');
        $parent = $this->makeParent();

        $link = $this->actingAs($parent)
            ->postJson('/api/v1/parent/children', ['student_email' => 'child@family.test'])
            ->json();

        $token = GuardianRelationship::where('parent_user_id', $parent->id)->value('verification_token');

        $this->actingAs($child)
            ->postJson('/api/v1/student/guardians/'.$token.'/approve')
            ->assertOk()
            ->assertJsonPath('status', 'guardian_approved');

        $this->actingAs($parent)
            ->getJson('/api/v1/parent/children/'.$child->id.'/progress')
            ->assertOk()
            ->assertJsonPath('student.id', $child->id);

        $this->actingAs($parent)
            ->getJson('/api/v1/parent/children/'.$child->id.'/attendance')
            ->assertOk();
    }

    public function test_a_parent_cannot_read_an_unrelated_child(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@family.test');
        $stranger = $this->makeStudent($tenant, 'Stranger', 'stranger@family.test');
        $parent = $this->makeParent();

        $this->actingAs($parent)
            ->getJson('/api/v1/parent/children/'.$stranger->id.'/invoices')
            ->assertStatus(403);
    }

    public function test_a_verified_parent_only_sees_their_own_children(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@family.test');
        $child = $this->makeStudent($tenant, 'Child', 'child@family.test');
        $parent = $this->makeParent();

        GuardianRelationship::create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $child->id,
            'relation' => 'father',
            'status' => 'verified',
            'verified_at' => now(),
        ]);

        TenantContext::runAs($tenant->id, fn () => AttendanceRecord::create([
            'tenant_id' => $tenant->id,
            'student_user_id' => $child->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]));

        $response = $this->actingAs($parent)->getJson('/api/v1/parent/children')->assertOk();

        $this->assertCount(1, $response->json('children'));
        $this->assertSame('Child', $response->json('children.0.name'));
    }
}
