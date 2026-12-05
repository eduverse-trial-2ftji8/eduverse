<?php

namespace App\Services\Mail;

use App\Mail\SystemMail;
use App\Models\Announcement;
use App\Models\Certificate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class NotificationMailer
{
    /**
     * @param  string[]  $cc
     */
    public function raw(string $to, string $subject, string $view, array $payload, string $locale = 'ar', array $cc = []): void
    {
        $mail = Mail::to($to);

        if ($cc !== []) {
            $mail->cc($cc);
        }

        $mail->send(new SystemMail($subject, $view, $payload, $locale));
    }

    public function invitation(string $email, string $role, string $acceptUrl, string $inviterName, string $locale = 'ar'): void
    {
        $this->raw(
            $email,
            $locale === 'ar' ? 'دعوة للانضمام إلى مساحة تعليمية على EDUVERSE' : 'You are invited to a teaching workspace on EDUVERSE',
            'invitation',
            ['role' => $role, 'accept_url' => $acceptUrl, 'inviter' => $inviterName],
            $locale,
        );
    }

    public function passwordReset(User $user, string $token): void
    {
        $url = rtrim((string) config('eduverse.frontend_url'), '/').'/reset-password?token='.$token.'&email='.urlencode($user->email);

        $this->raw(
            $user->email,
            $user->locale === 'ar' ? 'إعادة تعيين كلمة المرور' : 'Reset your password',
            'password-reset',
            ['name' => $user->name, 'url' => $url, 'minutes' => 60],
            $user->locale ?: 'ar',
        );
    }

    public function invoiceIssued(Invoice $invoice, User $student): void
    {
        $this->raw(
            $student->email,
            ($student->locale === 'ar' ? 'فاتورة جديدة ' : 'New invoice ').$invoice->number,
            'invoice',
            [
                'name' => $student->name,
                'number' => $invoice->number,
                'total' => number_format((float) $invoice->total, 2),
                'currency' => $invoice->currency,
                'due_at' => $invoice->due_at?->toDateString(),
                'url' => rtrim((string) config('eduverse.frontend_url'), '/').'/student/invoices',
            ],
            $student->locale ?: 'ar',
        );
    }

    public function paymentReceipt(Payment $payment, Invoice $invoice, User $student): void
    {
        $this->raw(
            $student->email,
            ($student->locale === 'ar' ? 'إيصال دفع ' : 'Payment receipt ').$invoice->number,
            'receipt',
            [
                'name' => $student->name,
                'number' => $invoice->number,
                'amount' => number_format((float) $payment->amount, 2),
                'currency' => $payment->currency ?: $invoice->currency,
                'paid_at' => ($payment->paid_at ?? now())->toDateTimeString(),
                'url' => rtrim((string) config('eduverse.frontend_url'), '/').'/student/invoices',
            ],
            $student->locale ?: 'ar',
        );
    }

    public function announcement(Announcement $announcement, User $recipient): void
    {
        $this->raw(
            $recipient->email,
            $announcement->title,
            'announcement',
            [
                'name' => $recipient->name,
                'title' => $announcement->title,
                'body' => $announcement->body,
            ],
            $recipient->locale ?: 'ar',
        );
    }

    public function certificateIssued(Certificate $certificate, User $student, string $downloadUrl): void
    {
        $this->raw(
            $student->email,
            ($student->locale === 'ar' ? 'شهادتك جاهزة ' : 'Your certificate is ready ').$certificate->serial,
            'certificate',
            [
                'name' => $student->name,
                'serial' => $certificate->serial,
                'course' => $certificate->meta['course_title'] ?? '',
                'url' => $downloadUrl,
            ],
            $student->locale ?: 'ar',
        );
    }

    public function supportReply(SupportTicket $ticket, SupportMessage $message, User $recipient): void
    {
        $this->raw(
            $recipient->email,
            ($recipient->locale === 'ar' ? 'رد جديد على تذكرتك ' : 'New reply on ticket ').'#'.$ticket->id,
            'support-reply',
            [
                'name' => $recipient->name,
                'subject' => $ticket->subject,
                'body' => $message->body,
                'url' => rtrim((string) config('eduverse.frontend_url'), '/').'/student/support',
            ],
            $recipient->locale ?: 'ar',
        );
    }
}
