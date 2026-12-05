<?php

namespace Tests\Feature;

use App\Jobs\SendAnnouncementEmails;
use App\Mail\SystemMail;
use App\Models\Announcement;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Mail\NotificationMailer;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_a_reset_email(): void
    {
        Mail::fake();
        $user = $this->makeUser('Sara', 'sara@student.test');

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('status', 'if_account_exists_email_sent');

        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($user->email) && $mail->viewName === 'password-reset');
    }

    public function test_an_invitation_sends_an_email_to_the_invitee(): void
    {
        Mail::fake();
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/staff/invite', ['email' => 'new.teacher@academy.test', 'role' => 'instructor'])
            ->assertCreated();

        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo('new.teacher@academy.test') && $mail->viewName === 'invitation');
    }

    public function test_issuing_an_invoice_emails_the_student(): void
    {
        Mail::fake();
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Omar', 'omar@student.test');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/invoices', [
                'student_user_id' => $student->id,
                'subtotal' => 500,
            ])->assertCreated();

        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($student->email) && $mail->viewName === 'invoice');
    }

    public function test_a_paid_payment_sends_a_receipt(): void
    {
        Mail::fake();
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Omar', 'omar@student.test');

        $invoice = TenantContext::runAs($tenant->id, fn () => Invoice::create([
            'tenant_id' => $tenant->id,
            'number' => 'INV-TEST-1',
            'student_user_id' => $student->id,
            'subtotal' => 500,
            'discount' => 0,
            'tax' => 0,
            'total' => 500,
            'currency' => 'EGP',
            'status' => 'unpaid',
            'issued_at' => now(),
        ]));

        $payment = TenantContext::runAs($tenant->id, fn () => Payment::create([
            'tenant_id' => $tenant->id,
            'invoice_id' => $invoice->id,
            'provider' => 'fake',
            'amount' => 500,
            'currency' => 'EGP',
            'status' => 'paid',
            'paid_at' => now(),
        ]));

        app(NotificationMailer::class)->paymentReceipt($payment, $invoice->fresh(), $student);

        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($student->email) && $mail->viewName === 'receipt');
    }

    public function test_an_announcement_is_fanned_out_to_enrolled_students(): void
    {
        Mail::fake();
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Mona', 'mona@student.test');

        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'title' => 'Biology',
            'slug' => 'biology',
            'price' => 200,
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

        $announcement = TenantContext::runAs($tenant->id, fn () => Announcement::create([
            'tenant_id' => $tenant->id,
            'title' => 'Exam next week',
            'body' => 'Unit 3 exam on Sunday.',
            'audience' => 'course',
            'course_id' => $course->id,
            'published_at' => now(),
            'created_by' => $owner->id,
        ]));

        (new SendAnnouncementEmails($announcement->id, $tenant->id))->handle(app(NotificationMailer::class));

        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($student->email) && $mail->viewName === 'announcement');
    }
}
