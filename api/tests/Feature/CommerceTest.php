<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    protected function enrolledCourse($tenant, $owner, $student, string $title = 'Algebra'): Course
    {
        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'title' => $title,
            'slug' => strtolower($title).'-'.uniqid(),
            'price' => 500,
            'currency' => 'EGP',
            'status' => 'published',
            'created_by' => $owner->id,
        ]));

        TenantContext::runAs($tenant->id, fn () => CourseEnrollment::create([
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'student_user_id' => $student->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]));

        return $course;
    }

    public function test_a_certificate_requires_an_enrolled_student(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');

        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'title' => 'Chemistry',
            'slug' => 'chemistry',
            'price' => 500,
            'currency' => 'EGP',
            'status' => 'published',
            'created_by' => $owner->id,
        ]));

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/certificates', [
                'course_id' => $course->id,
                'student_user_id' => $student->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_enrolled');
    }

    public function test_issuing_the_same_certificate_twice_returns_the_same_serial(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');
        $course = $this->enrolledCourse($tenant, $owner, $student);

        $first = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/certificates', [
                'course_id' => $course->id,
                'student_user_id' => $student->id,
                'send_email' => false,
            ])->assertCreated()->json('certificate');

        $second = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/certificates', [
                'course_id' => $course->id,
                'student_user_id' => $student->id,
                'send_email' => false,
            ])->assertCreated()->json('certificate');

        $this->assertSame($first['serial'], $second['serial']);
        $this->assertCount(1, $this->actingAsTenant($student, $tenant)->getJson('/api/v1/student/certificates')->json('certificates'));
    }

    public function test_another_student_cannot_download_a_certificate(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');
        $other = $this->makeStudent($tenant, 'Hany', 'hany@student.test');
        $course = $this->enrolledCourse($tenant, $owner, $student);

        $certificate = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/certificates', [
                'course_id' => $course->id,
                'student_user_id' => $student->id,
                'send_email' => false,
            ])->json('certificate');

        $this->actingAsTenant($other, $tenant)
            ->get('/api/v1/student/certificates/'.$certificate['id'].'/pdf')
            ->assertForbidden();
    }

    public function test_a_coupon_discounts_an_invoice_and_counts_the_use(): void
    {
        Mail::fake();
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/coupons', [
                'code' => 'WELCOME20',
                'type' => 'percent',
                'value' => 20,
                'max_uses' => 5,
            ])->assertCreated();

        $invoice = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/invoices', [
                'student_user_id' => $student->id,
                'subtotal' => 1000,
                'coupon_code' => 'welcome20',
            ])->assertCreated()->json('invoice');

        $this->assertEquals(200.0, (float) $invoice['discount']);
        $this->assertEquals(800.0, (float) $invoice['total']);
        $this->assertDatabaseHas('coupons', ['code' => 'WELCOME20', 'used_count' => 1]);
        $this->assertDatabaseHas('coupon_redemptions', ['invoice_id' => $invoice['id']]);
    }

    public function test_an_expired_or_exhausted_coupon_is_rejected(): void
    {
        Mail::fake();
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');

        $coupon = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/coupons', [
                'code' => 'OLD10',
                'type' => 'fixed',
                'value' => 100,
                'max_uses' => 1,
            ])->json('coupon');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/invoices', [
                'student_user_id' => $student->id,
                'subtotal' => 500,
                'coupon_code' => 'OLD10',
            ])->assertCreated();

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/invoices', [
                'student_user_id' => $student->id,
                'subtotal' => 500,
                'coupon_code' => 'OLD10',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'coupon_exhausted');

        $this->actingAsTenant($owner, $tenant)
            ->patchJson('/api/v1/teacher/coupons/'.$coupon['id'], ['expires_at' => now()->subDay()->toDateTimeString()])
            ->assertOk();

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/invoices', [
                'student_user_id' => $student->id,
                'subtotal' => 500,
                'coupon_code' => 'OLD10',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'coupon_expired');
    }

    public function test_a_percentage_coupon_cannot_exceed_one_hundred(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/coupons', ['code' => 'BAD', 'type' => 'percent', 'value' => 150])
            ->assertStatus(422);
    }

    public function test_a_learning_path_tracks_student_progress(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');
        $course = $this->enrolledCourse($tenant, $owner, $student);

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/learning-paths', [
                'title' => 'Term 1 track',
                'course_ids' => [$course->id],
            ])->assertCreated();

        $paths = $this->actingAsTenant($student, $tenant)
            ->getJson('/api/v1/student/learning-paths')
            ->assertOk()
            ->json('paths');

        $this->assertSame('Term 1 track', $paths[0]['title']);
        $this->assertTrue($paths[0]['courses'][0]['enrolled']);
    }
}
