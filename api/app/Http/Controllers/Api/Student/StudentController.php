<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LiveSession;
use App\Services\ExamGradingService;
use App\Services\Payments\PaymentService;
use App\Services\Video\VideoService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class StudentController extends Controller
{
    public function __construct(
        protected VideoService $video,
        protected PaymentService $payments,
        protected ExamGradingService $grading,
    ) {}

    public function dashboard(Request $request)
    {
        $user = $request->user();
        $enrollments = CourseEnrollment::where('student_user_id', $user->id)->with('course:id,title,cover_path')->get();

        return response()->json([
            'tenant' => TenantContext::tenant()?->only(['id', 'name', 'slug']),
            'courses' => $enrollments->map(fn ($e) => [
                'course_id' => $e->course_id,
                'title' => $e->course?->title,
                'progress' => $e->progress_percent,
                'status' => $e->status,
            ]),
            'today_sessions' => LiveSession::whereDate('starts_at', now()->toDateString())->get(['id', 'title', 'starts_at', 'join_url']),
            'upcoming_exams' => Exam::where('status', 'published')->where('starts_at', '>=', now())
                ->orderBy('starts_at')->limit(5)->get(['id', 'title', 'starts_at', 'duration_minutes']),
            'pending_assignments' => Assignment::where('status', 'published')->where('due_at', '>=', now())
                ->orderBy('due_at')->limit(5)->get(['id', 'title', 'due_at']),
            'attendance_summary' => [
                'present' => AttendanceRecord::where('student_user_id', $user->id)->where('status', 'present')->count(),
                'absent' => AttendanceRecord::where('student_user_id', $user->id)->where('status', 'absent')->count(),
            ],
            'payment_status' => [
                'unpaid' => Invoice::where('student_user_id', $user->id)->where('status', 'unpaid')->count(),
                'paid_total' => (float) Invoice::where('student_user_id', $user->id)->where('status', 'paid')->sum('total'),
            ],
            'notifications_unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function teachers(Request $request)
    {
        return response()->json([
            'teachers' => $request->user()->memberships()->where('role', 'student')->get()->map(function ($m) {
                $tenant = \App\Models\Tenant::find($m->tenant_id);

                return [
                    'tenant_id' => $m->tenant_id,
                    'name' => $tenant?->name,
                    'slug' => $tenant?->slug,
                    'status' => $m->status,
                ];
            }),
        ]);
    }

    public function courses(Request $request)
    {
        $enrollments = CourseEnrollment::where('student_user_id', $request->user()->id)
            ->with('course.sections.lessons:id,course_id,section_id,title,type,duration_seconds,position,status')
            ->get();

        return response()->json(['enrollments' => $enrollments]);
    }

    public function enroll(Request $request)
    {
        $data = $request->validate([
            'course_id' => ['required', 'exists:courses,id'],
            'provider' => ['nullable', 'string'],
        ]);

        $course = Course::where('status', 'published')->findOrFail($data['course_id']);
        $user = $request->user();

        $existing = CourseEnrollment::where('course_id', $course->id)
            ->where('student_user_id', $user->id)->first();

        if ($existing && $existing->status === 'active') {
            return response()->json(['status' => 'already_enrolled', 'course_id' => $course->id]);
        }

        if ((float) $course->price <= 0) {
            $enrollment = CourseEnrollment::updateOrCreate(
                ['tenant_id' => $course->tenant_id, 'course_id' => $course->id, 'student_user_id' => $user->id],
                ['status' => 'active', 'enrolled_at' => now()]
            );

            return response()->json(['status' => 'enrolled', 'enrollment' => $enrollment]);
        }

        $invoice = $this->payments->createInvoice([
            'student_user_id' => $user->id,
            'course_id' => $course->id,
            'subtotal' => $course->price,
            'currency' => $course->currency,
        ]);

        $checkout = $this->payments->checkout($invoice, $data['provider'] ?? null);

        return response()->json([
            'status' => 'payment_required',
            'invoice' => $invoice->only(['id', 'number', 'total', 'currency', 'status']),
            'checkout' => $checkout,
        ], 202);
    }

    public function lesson(Request $request, Lesson $lesson)
    {
        $user = $request->user();

        if ($lesson->status !== 'published') {
            return response()->json(['message' => 'Lesson not published.', 'code' => 'lesson_unpublished'], 404);
        }

        $enrolled = CourseEnrollment::where('course_id', $lesson->course_id)
            ->where('student_user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        if (! $enrolled && ! $lesson->is_free) {
            return response()->json(['message' => 'Enroll in the course to open this lesson.', 'code' => 'not_enrolled'], 403);
        }

        $payload = [
            'lesson' => $lesson->only(['id', 'title', 'type', 'content', 'duration_seconds']),
            'resources' => $lesson->resources()->get(['id', 'type', 'title', 'url', 'path']),
        ];

        if ($lesson->video_asset_id) {
            try {
                $payload['playback'] = $this->video->issuePlayback($user, $lesson->videoAsset);
            } catch (\Throwable $e) {
                $payload['playback_error'] = $e->getMessage();
            }
        }

        $payload['progress'] = LessonProgress::firstOrCreate(
            ['lesson_id' => $lesson->id, 'student_user_id' => $user->id],
            ['status' => 'in_progress']
        );

        return response()->json($payload);
    }

    public function updateProgress(Request $request, Lesson $lesson)
    {
        $data = $request->validate([
            'watched_seconds' => ['nullable', 'integer', 'min:0'],
            'completed' => ['nullable', 'boolean'],
        ]);

        $progress = LessonProgress::firstOrCreate(
            ['lesson_id' => $lesson->id, 'student_user_id' => $request->user()->id],
            ['status' => 'in_progress']
        );

        $progress->watched_seconds = max((int) $progress->watched_seconds, (int) ($data['watched_seconds'] ?? 0));

        if ($data['completed'] ?? false) {
            $progress->status = 'completed';
            $progress->completed_at = now();
        }

        $progress->save();
        $this->recalculateCourseProgress($lesson->course_id, $request->user()->id);

        return response()->json(['progress' => $progress]);
    }

    protected function recalculateCourseProgress(int $courseId, int $userId): void
    {
        $lessonIds = Lesson::where('course_id', $courseId)->where('status', 'published')->pluck('id');
        if ($lessonIds->isEmpty()) {
            return;
        }

        $completed = LessonProgress::whereIn('lesson_id', $lessonIds)
            ->where('student_user_id', $userId)
            ->where('status', 'completed')
            ->count();

        CourseEnrollment::where('course_id', $courseId)
            ->where('student_user_id', $userId)
            ->update(['progress_percent' => (int) round($completed / $lessonIds->count() * 100)]);
    }

    public function exams(Request $request)
    {
        $courseIds = CourseEnrollment::where('student_user_id', $request->user()->id)->pluck('course_id');

        $exams = Exam::where('status', 'published')
            ->where(fn ($q) => $q->whereIn('course_id', $courseIds)->orWhereNull('course_id'))
            ->get(['id', 'title', 'course_id', 'starts_at', 'ends_at', 'duration_minutes', 'attempt_limit', 'pass_mark']);

        return response()->json(['exams' => $exams]);
    }

    public function startExam(Request $request, Exam $exam)
    {
        $user = $request->user();

        if ($exam->status !== 'published') {
            return response()->json(['message' => 'Exam is not open.', 'code' => 'exam_closed'], 403);
        }

        if ($exam->starts_at && $exam->starts_at->isFuture()) {
            return response()->json(['message' => 'Exam has not started.', 'code' => 'exam_not_started'], 403);
        }

        if ($exam->ends_at && $exam->ends_at->isPast()) {
            return response()->json(['message' => 'Exam window closed.', 'code' => 'exam_expired'], 403);
        }

        $attempts = ExamAttempt::where('exam_id', $exam->id)->where('student_user_id', $user->id)->count();

        if ($attempts >= $exam->attempt_limit) {
            return response()->json(['message' => 'Attempt limit reached.', 'code' => 'attempt_limit'], 403);
        }

        $attempt = ExamAttempt::create([
            'exam_id' => $exam->id,
            'student_user_id' => $user->id,
            'started_at' => now(),
            'expires_at' => now()->addMinutes($exam->duration_minutes),
            'status' => 'in_progress',
            'max_score' => (float) $exam->examQuestions()->sum('points'),
            'integrity' => ['ip' => $request->ip(), 'user_agent' => $request->userAgent()],
        ]);

        $questions = $exam->questions()->get()->map(fn ($q) => [
            'id' => $q->id,
            'type' => $q->type,
            'prompt' => $q->prompt,
            'options' => $q->options,
            'points' => (float) ($q->pivot->points ?? $q->points),
        ]);

        if ($exam->shuffle_questions) {
            $questions = $questions->shuffle()->values();
        }

        return response()->json([
            'attempt' => $attempt->only(['id', 'exam_id', 'started_at', 'expires_at']),
            'exam' => $exam->only(['id', 'title', 'duration_minutes', 'pass_mark']),
            'questions' => $questions,
        ], 201);
    }

    public function submitExam(Request $request, ExamAttempt $attempt)
    {
        $user = $request->user();

        if ($attempt->student_user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.', 'code' => 'not_your_attempt'], 403);
        }

        if ($attempt->status !== 'in_progress') {
            return response()->json(['message' => 'Attempt already submitted.', 'code' => 'already_submitted'], 409);
        }

        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable'],
        ]);

        $late = $attempt->expires_at && $attempt->expires_at->isPast();
        $result = $this->grading->grade($attempt, $data['answers']);

        return response()->json([
            'attempt_id' => $attempt->id,
            'submitted_at' => $attempt->fresh()->submitted_at,
            'late' => $late,
            'score' => $result['score'],
            'max_score' => $result['max_score'],
            'needs_review' => $result['needs_review'],
            'passed' => $result['passed'],
        ]);
    }

    public function attempts(Request $request)
    {
        return response()->json([
            'attempts' => ExamAttempt::with('exam:id,title')
                ->where('student_user_id', $request->user()->id)
                ->orderByDesc('id')->get(),
        ]);
    }

    public function assignments(Request $request)
    {
        return response()->json([
            'assignments' => Assignment::where('status', 'published')->orderBy('due_at')->get(),
            'submissions' => AssignmentSubmission::where('student_user_id', $request->user()->id)->get(),
        ]);
    }

    public function submitAssignment(Request $request, Assignment $assignment)
    {
        $data = $request->validate([
            'content' => ['nullable', 'string'],
            'file_path' => ['nullable', 'string', 'max:255'],
        ]);

        $isLate = $assignment->due_at && $assignment->due_at->isPast();

        if ($isLate && ! $assignment->allow_late) {
            return response()->json(['message' => 'Deadline passed and late submissions are disabled.', 'code' => 'late_submission_blocked'], 422);
        }

        $submission = AssignmentSubmission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_user_id' => $request->user()->id],
            [
                'content' => $data['content'] ?? null,
                'file_path' => $data['file_path'] ?? null,
                'submitted_at' => Carbon::now(),
                'is_late' => (bool) $isLate,
                'status' => 'submitted',
            ]
        );

        return response()->json(['submission' => $submission]);
    }

    public function invoices(Request $request)
    {
        return response()->json([
            'invoices' => Invoice::where('student_user_id', $request->user()->id)->orderByDesc('id')->get(),
        ]);
    }

    public function payInvoice(Request $request, Invoice $invoice)
    {
        if ($invoice->student_user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.', 'code' => 'not_your_invoice'], 403);
        }

        $data = $request->validate(['provider' => ['nullable', 'string']]);

        return response()->json($this->payments->checkout($invoice, $data['provider'] ?? null));
    }

    public function notifications(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'notifications' => $user->notifications()->limit(50)->get(),
        ]);
    }

    public function markNotification(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return response()->json(['status' => 'read']);
    }

    public function approveGuardian(Request $request, string $token)
    {
        $link = \App\Models\GuardianRelationship::where('verification_token', $token)->firstOrFail();

        if ($link->student_user_id !== $request->user()->id) {
            return response()->json(['message' => 'This link is not for your account.', 'code' => 'guardian_mismatch'], 403);
        }

        $link->update(['status' => 'verified', 'verified_at' => now(), 'verification_token' => null]);

        return response()->json(['status' => 'guardian_approved']);
    }
}
