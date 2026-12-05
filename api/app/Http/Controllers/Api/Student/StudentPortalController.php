<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\LearningPath;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Certificates\CertificateService;
use App\Services\Storage\StorageQuotaExceeded;
use App\Services\Storage\StorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class StudentPortalController extends Controller
{
    public function __construct(
        protected CertificateService $certificates,
        protected StorageService $storage,
    ) {}

    public function certificates(Request $request)
    {
        return response()->json([
            'certificates' => Certificate::where('student_user_id', $request->user()->id)
                ->with('course:id,title')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function certificatePdf(Request $request, Certificate $certificate)
    {
        abort_unless($certificate->student_user_id === $request->user()->id, 403);

        $bytes = $this->certificates->pdf($certificate);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="certificate-'.$certificate->serial.'.pdf"',
        ]);
    }

    public function learningPaths(Request $request)
    {
        $studentId = $request->user()->id;

        $paths = LearningPath::orderBy('id')->get()->map(function (LearningPath $path) use ($studentId) {
            $courses = Course::whereIn('id', $path->course_ids ?? [])->get(['id', 'title']);

            $items = $courses->map(function (Course $course) use ($studentId) {
                $lessonIds = Lesson::where('course_id', $course->id)->where('status', 'published')->pluck('id');
                $completed = $lessonIds->isEmpty() ? 0 : LessonProgress::where('student_user_id', $studentId)
                    ->whereIn('lesson_id', $lessonIds)
                    ->where('status', 'completed')
                    ->count();

                return [
                    'course_id' => $course->id,
                    'title' => $course->title,
                    'lessons' => $lessonIds->count(),
                    'completed' => $completed,
                    'progress' => $lessonIds->isEmpty() ? 0 : (int) round(($completed / $lessonIds->count()) * 100),
                    'enrolled' => CourseEnrollment::where('course_id', $course->id)->where('student_user_id', $studentId)->exists(),
                ];
            });

            return [
                'id' => $path->id,
                'title' => $path->title,
                'courses' => $items,
                'progress' => $items->isEmpty() ? 0 : (int) round($items->avg('progress')),
            ];
        });

        return response()->json(['paths' => $paths]);
    }

    public function uploadSubmission(Request $request, Assignment $assignment)
    {
        $request->validate([
            'file' => ['required', 'file'],
            'content' => ['nullable', 'string'],
        ]);

        $isLate = $assignment->due_at && $assignment->due_at->isPast();

        if ($isLate && ! $assignment->allow_late) {
            return response()->json(['message' => 'Deadline passed and late submissions are disabled.', 'code' => 'late_submission_blocked'], 422);
        }

        try {
            $asset = $this->storage->storeUpload($request->file('file'), 'assignment', $request->user(), 'assignments/'.$assignment->id);
        } catch (StorageQuotaExceeded) {
            return response()->json(['message' => 'Storage limit reached.', 'code' => 'storage_limit'], 422);
        }

        $submission = AssignmentSubmission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_user_id' => $request->user()->id],
            [
                'content' => $request->input('content'),
                'file_path' => $asset->path,
                'submitted_at' => Carbon::now(),
                'is_late' => (bool) $isLate,
                'status' => 'submitted',
            ],
        );

        return response()->json(['submission' => $submission, 'asset_id' => $asset->id], 201);
    }

    public function tickets(Request $request)
    {
        return response()->json([
            'tickets' => SupportTicket::where('user_id', $request->user()->id)
                ->withCount('messages')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function openTicket(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:30'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $ticket = SupportTicket::create([
            'user_id' => $request->user()->id,
            'subject' => $data['subject'],
            'category' => $data['category'] ?? 'general',
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'open',
            'sla_due_at' => now()->addDay(),
        ]);

        $message = SupportMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_internal' => false,
        ]);

        return response()->json(['ticket' => $ticket, 'message' => $message], 201);
    }

    public function replyTicket(Request $request, SupportTicket $ticket)
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $message = SupportMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_internal' => false,
        ]);

        $ticket->update(['status' => 'open']);

        return response()->json(['message' => $message], 201);
    }
}
