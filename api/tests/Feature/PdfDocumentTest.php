<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_invoice_pdf_is_rendered(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'محمود سيد', 'mahmoud@student.test');

        $invoice = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/invoices', [
                'student_user_id' => $student->id,
                'subtotal' => 1250,
                'tax' => 0,
            ])->assertCreated()->json('invoice');

        $response = $this->actingAsTenant($owner, $tenant)
            ->get('/api/v1/teacher/invoices/'.$invoice['id'].'/pdf');

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertGreaterThan(2000, strlen($response->getContent()));
    }

    public function test_a_certificate_pdf_is_rendered_for_the_student(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Mona Ali', 'mona@student.test');

        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'title' => 'الرياضيات - الثالث الثانوي',
            'slug' => 'math-g12',
            'price' => 400,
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

        $certificate = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/certificates', [
                'course_id' => $course->id,
                'student_user_id' => $student->id,
                'send_email' => false,
            ])->assertCreated()->json('certificate');

        $response = $this->actingAsTenant($student, $tenant)
            ->get('/api/v1/student/certificates/'.$certificate['id'].'/pdf');

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_a_finance_report_pdf_is_rendered(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        TenantContext::runAs($tenant->id, fn () => Invoice::create([
            'tenant_id' => $tenant->id,
            'number' => 'INV-PDF-1',
            'subtotal' => 900,
            'discount' => 0,
            'tax' => 0,
            'total' => 900,
            'currency' => 'EGP',
            'status' => 'paid',
            'issued_at' => now(),
            'paid_at' => now(),
        ]));

        $response = $this->actingAsTenant($owner, $tenant)->get('/api/v1/teacher/reports/finance.pdf');

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_a_certificate_serial_can_be_verified_publicly(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Mona Ali', 'mona@student.test');

        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'title' => 'Physics',
            'slug' => 'physics',
            'price' => 400,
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

        $serial = TenantContext::runAs($tenant->id, fn () => Certificate::create([
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'student_user_id' => $student->id,
            'serial' => 'EDU-ACAD-TEST1234',
            'issued_at' => now(),
            'meta' => ['student_name' => 'Mona Ali', 'course_title' => 'Physics'],
        ]))->serial;

        $this->getJson('/api/v1/certificates/verify/'.$serial)
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('course', 'Physics');

        $this->getJson('/api/v1/certificates/verify/EDU-UNKNOWN')
            ->assertNotFound()
            ->assertJsonPath('valid', false);
    }
}
