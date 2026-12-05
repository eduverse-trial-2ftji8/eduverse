<?php

namespace App\Http\Controllers\Api\Parent;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\CourseEnrollment;
use App\Models\ExamAttempt;
use App\Models\GuardianRelationship;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ParentController extends Controller
{
    public function children(Request $request)
    {
        $links = GuardianRelationship::with('student:id,name,email')
            ->where('parent_user_id', $request->user()->id)
            ->get();

        return response()->json([
            'children' => $links->map(fn ($l) => [
                'student_user_id' => $l->student_user_id,
                'name' => $l->student?->name,
                'relation' => $l->relation,
                'status' => $l->status,
                'verified_at' => $l->verified_at,
            ]),
        ]);
    }

    /**
     * A parent can only ask; the student must approve before any data is
     * visible. The token is handed to the student out of band.
     */
    public function linkChild(Request $request)
    {
        $data = $request->validate([
            'student_email' => ['required', 'email'],
            'relation' => ['nullable', 'in:father,mother,guardian'],
        ]);

        $student = User::where('email', $data['student_email'])->first();

        if (! $student) {
            return response()->json(['message' => 'No student account with that email.', 'code' => 'student_not_found'], 404);
        }

        if ($student->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot link your own account.', 'code' => 'self_link'], 422);
        }

        $link = GuardianRelationship::firstOrCreate(
            ['parent_user_id' => $request->user()->id, 'student_user_id' => $student->id],
            [
                'relation' => $data['relation'] ?? 'guardian',
                'status' => 'pending',
                'verification_token' => Str::random(40),
            ]
        );

        return response()->json([
            'link' => $link->only(['id', 'student_user_id', 'status', 'relation']),
            'approval_path' => $link->status === 'pending'
                ? '/api/v1/student/guardians/'.$link->verification_token.'/approve'
                : null,
            'note' => 'The student signs in and opens the approval path to confirm the relationship.',
        ], 201);
    }

    protected function verifiedChild(Request $request, int $studentUserId): User
    {
        $link = GuardianRelationship::where('parent_user_id', $request->user()->id)
            ->where('student_user_id', $studentUserId)
            ->where('status', 'verified')
            ->first();

        if (! $link) {
            abort(403, 'Guardian relationship not verified.');
        }

        return User::findOrFail($studentUserId);
    }

    public function progress(Request $request, int $student)
    {
        $child = $this->verifiedChild($request, $student);

        return response()->json([
            'student' => $child->only(['id', 'name']),
            'courses' => CourseEnrollment::where('student_user_id', $child->id)
                ->with('course:id,title')
                ->get(['id', 'course_id', 'status', 'progress_percent']),
            'exams' => ExamAttempt::where('student_user_id', $child->id)
                ->with('exam:id,title')
                ->get(['id', 'exam_id', 'score', 'max_score', 'passed', 'status']),
        ]);
    }

    public function attendance(Request $request, int $student)
    {
        $child = $this->verifiedChild($request, $student);

        return response()->json([
            'student' => $child->only(['id', 'name']),
            'records' => AttendanceRecord::where('student_user_id', $child->id)
                ->orderByDesc('date')->limit(60)->get(['date', 'status', 'notes']),
        ]);
    }

    public function invoices(Request $request, int $student)
    {
        $child = $this->verifiedChild($request, $student);

        return response()->json([
            'student' => $child->only(['id', 'name']),
            'invoices' => Invoice::where('student_user_id', $child->id)
                ->orderByDesc('id')->get(['id', 'number', 'total', 'currency', 'status', 'paid_at']),
        ]);
    }
}
