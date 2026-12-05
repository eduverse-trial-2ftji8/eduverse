<?php

namespace App\Services\Certificates;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\User;
use App\Services\Pdf\PdfService;
use App\Support\TenantContext;
use Illuminate\Support\Str;
use RuntimeException;

class CertificateService
{
    public function __construct(protected PdfService $pdf) {}

    public function issue(Course $course, User $student, ?User $issuedBy = null): Certificate
    {
        $enrolled = CourseEnrollment::where('course_id', $course->id)
            ->where('student_user_id', $student->id)
            ->exists();

        if (! $enrolled) {
            throw new RuntimeException('The student is not enrolled in this course.');
        }

        $existing = Certificate::where('course_id', $course->id)
            ->where('student_user_id', $student->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        return Certificate::create([
            'tenant_id' => TenantContext::id(),
            'course_id' => $course->id,
            'student_user_id' => $student->id,
            'serial' => $this->serial(),
            'issued_at' => now(),
            'meta' => [
                'student_name' => $student->name,
                'course_title' => $course->title,
                'tenant_name' => TenantContext::tenant()?->name,
                'issued_by' => $issuedBy?->name,
            ],
        ]);
    }

    public function pdf(Certificate $certificate): string
    {
        return $this->pdf->certificate($certificate, $this->verifyUrl($certificate->serial));
    }

    public function verifyUrl(string $serial): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/certificates/verify/'.$serial;
    }

    protected function serial(): string
    {
        $tenant = TenantContext::tenant();
        $prefix = Str::upper(Str::substr($tenant?->slug ?: 'edu', 0, 6));

        return sprintf('EDU-%s-%s', $prefix, Str::upper(Str::random(8)));
    }
}
