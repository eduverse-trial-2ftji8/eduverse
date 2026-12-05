<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\TeacherBalance;
use App\Services\Payments\FakeGateway;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function makePaidCourseContext(): array
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@payments.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@payments.test');

        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'tenant_id' => $tenant->id,
            'title' => 'Paid Course',
            'slug' => 'paid-course',
            'price' => 750,
            'status' => 'published',
            'published_at' => now(),
        ]));

        return [$tenant, $owner, $student, $course];
    }

    public function test_checkout_never_marks_an_invoice_paid_by_itself(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $response = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->assertStatus(202);

        $invoiceId = $response->json('invoice.id');

        $this->assertSame('unpaid', Invoice::withoutGlobalScopes()->find($invoiceId)->status);
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoiceId, 'status' => 'pending']);
    }

    public function test_a_signed_webhook_settles_the_invoice_and_creates_ledger_entries(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $checkout = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->assertStatus(202)
            ->json();

        $payload = FakeGateway::signedPayload($checkout['checkout']['provider_ref'], 750.0, 'EGP', 'paid');

        $this->withHeader('X-Sandbox-Signature', $payload['signature'])
            ->postJson('/api/v1/payments/webhook/fake', ['data' => $payload['data']])
            ->assertOk()
            ->assertJsonPath('status', 'paid');

        $invoice = Invoice::withoutGlobalScopes()->find($checkout['invoice']['id']);
        $this->assertSame('paid', $invoice->status);

        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->id,
            'entry_type' => 'payment',
            'credit' => 750,
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->id,
            'entry_type' => 'commission',
            'debit' => 75,
        ]);
        $this->assertSame(675.0, (float) TeacherBalance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('available'));

        // Payment grants access to the course.
        $this->assertDatabaseHas('course_enrollments', [
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'student_user_id' => $student->id,
            'status' => 'active',
        ]);
    }

    public function test_a_repeated_webhook_does_not_double_charge_or_double_enrol(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $checkout = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->json();

        $payload = FakeGateway::signedPayload($checkout['checkout']['provider_ref'], 750.0, 'EGP', 'paid', 'evt_fixed_1');

        foreach ([1, 2, 3] as $ignored) {
            $this->withHeader('X-Sandbox-Signature', $payload['signature'])
                ->postJson('/api/v1/payments/webhook/fake', ['data' => $payload['data']])
                ->assertOk();
        }

        $this->assertSame(1, LedgerEntry::withoutGlobalScopes()->where('entry_type', 'payment')->count());
        $this->assertSame(1, CourseEnrollment::withoutGlobalScopes()->where('course_id', $course->id)->count());
        $this->assertSame(675.0, (float) TeacherBalance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('available'));
    }

    public function test_a_webhook_with_a_bad_signature_is_rejected(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $checkout = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->json();

        $payload = FakeGateway::signedPayload($checkout['checkout']['provider_ref'], 750.0, 'EGP', 'paid');

        $this->withHeader('X-Sandbox-Signature', 'not-the-right-signature')
            ->postJson('/api/v1/payments/webhook/fake', ['data' => $payload['data']])
            ->assertStatus(400)
            ->assertJsonPath('status', 'invalid_signature');

        $this->assertSame('unpaid', Invoice::withoutGlobalScopes()->find($checkout['invoice']['id'])->status);
    }

    public function test_an_amount_mismatch_is_rejected(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $checkout = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->json();

        $payload = FakeGateway::signedPayload($checkout['checkout']['provider_ref'], 1.0, 'EGP', 'paid');

        $this->withHeader('X-Sandbox-Signature', $payload['signature'])
            ->postJson('/api/v1/payments/webhook/fake', ['data' => $payload['data']])
            ->assertStatus(409)
            ->assertJsonPath('status', 'amount_mismatch');

        $this->assertSame('unpaid', Invoice::withoutGlobalScopes()->find($checkout['invoice']['id'])->status);
        $this->assertDatabaseHas('payment_events', ['status' => 'amount_mismatch']);
    }

    public function test_a_failed_payment_does_not_grant_access(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $checkout = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->json();

        $payload = FakeGateway::signedPayload($checkout['checkout']['provider_ref'], 750.0, 'EGP', 'failed');

        $this->withHeader('X-Sandbox-Signature', $payload['signature'])
            ->postJson('/api/v1/payments/webhook/fake', ['data' => $payload['data']])
            ->assertOk()
            ->assertJsonPath('status', 'failed');

        $this->assertDatabaseHas('payments', ['invoice_id' => $checkout['invoice']['id'], 'status' => 'failed']);
        $this->assertDatabaseMissing('course_enrollments', ['course_id' => $course->id]);
    }

    public function test_the_sandbox_completion_endpoint_drives_the_full_flow(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $checkout = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->json();

        $this->getJson('/api/v1/payments/sandbox/'.$checkout['checkout']['provider_ref'].'/complete')
            ->assertOk()
            ->assertJsonPath('payment.status', 'paid');
    }

    public function test_teacher_finance_summary_reconciles_with_the_ledger(): void
    {
        [$tenant, $owner, $student, $course] = $this->makePaidCourseContext();

        $checkout = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'fake'])
            ->json();

        $payload = FakeGateway::signedPayload($checkout['checkout']['provider_ref'], 750.0, 'EGP', 'paid');
        $this->withHeader('X-Sandbox-Signature', $payload['signature'])
            ->postJson('/api/v1/payments/webhook/fake', ['data' => $payload['data']])
            ->assertOk();

        $this->actingAsTenant($owner, $tenant)
            ->getJson('/api/v1/teacher/finance/summary')
            ->assertOk()
            ->assertJsonPath('reconciliation.balanced', true)
            ->assertJsonPath('balance.available', 675);
    }

    public function test_unconfigured_real_gateways_fail_loudly(): void
    {
        [$tenant, , $student, $course] = $this->makePaidCourseContext();

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id, 'provider' => 'paymob'])
            ->assertStatus(500);
    }
}
