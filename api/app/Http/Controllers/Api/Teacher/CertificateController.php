<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Certificates\CertificateService;
use App\Services\Mail\NotificationMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CertificateController extends Controller
{
    public function __construct(
        protected CertificateService $certificates,
        protected NotificationMailer $mailer,
        protected AuditLogger $audit,
    ) {}

    public function index(Request $request)
    {
        $query = Certificate::query()->with(['course:id,title', 'student:id,name,email'])->orderByDesc('id');

        if ($courseId = $request->query('course_id')) {
            $query->where('course_id', $courseId);
        }

        return response()->json($query->paginate(25));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'course_id' => ['required', 'exists:courses,id'],
            'student_user_id' => ['required', 'exists:users,id'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $course = Course::findOrFail($data['course_id']);
        $student = User::findOrFail($data['student_user_id']);

        try {
            $certificate = $this->certificates->issue($course, $student, $request->user());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'code' => 'not_enrolled'], 422);
        }

        $this->audit->log('certificate.issued', $certificate, [], ['serial' => $certificate->serial], $request);

        if ($data['send_email'] ?? true) {
            try {
                $this->mailer->certificateIssued($certificate, $student, $this->certificates->verifyUrl($certificate->serial));
            } catch (\Throwable $exception) {
                Log::warning('Certificate email failed', ['certificate' => $certificate->id, 'error' => $exception->getMessage()]);
            }
        }

        return response()->json(['certificate' => $certificate], 201);
    }

    public function pdf(Certificate $certificate)
    {
        $bytes = $this->certificates->pdf($certificate);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="certificate-'.$certificate->serial.'.pdf"',
        ]);
    }

    public function verify(string $serial)
    {
        $certificate = Certificate::withoutGlobalScopes()->where('serial', $serial)->first();

        if (! $certificate) {
            return response()->json(['valid' => false, 'message' => 'Certificate not found.'], 404);
        }

        return response()->json([
            'valid' => true,
            'serial' => $certificate->serial,
            'student_name' => $certificate->meta['student_name'] ?? null,
            'course' => $certificate->meta['course_title'] ?? null,
            'issued_at' => $certificate->issued_at?->toDateString(),
        ]);
    }
}
