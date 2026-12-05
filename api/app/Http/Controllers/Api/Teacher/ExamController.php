<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExamController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function index(Request $request)
    {
        $query = Exam::query()->withCount('questions', 'attempts');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->orderByDesc('id')->paginate(25));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'attempt_limit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'pass_mark' => ['nullable', 'numeric', 'min:0'],
            'shuffle_questions' => ['nullable', 'boolean'],
            'shuffle_options' => ['nullable', 'boolean'],
            'question_ids' => ['nullable', 'array'],
            'question_ids.*' => ['integer', 'exists:questions,id'],
        ]);

        $exam = DB::transaction(function () use ($data, $request) {
            $exam = Exam::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'course_id' => $data['course_id'] ?? null,
                'group_id' => $data['group_id'] ?? null,
                'duration_minutes' => $data['duration_minutes'] ?? 60,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'attempt_limit' => $data['attempt_limit'] ?? 1,
                'pass_mark' => $data['pass_mark'] ?? 50,
                'shuffle_questions' => $data['shuffle_questions'] ?? false,
                'shuffle_options' => $data['shuffle_options'] ?? false,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            foreach (array_values($data['question_ids'] ?? []) as $i => $questionId) {
                $exam->examQuestions()->create([
                    'question_id' => $questionId,
                    'position' => $i,
                ]);
            }

            return $exam;
        });

        $this->audit->log('exam.created', $exam, [], $exam->toArray(), $request);

        return response()->json(['exam' => $exam->load('questions')], 201);
    }

    public function addQuestions(Request $request, Exam $exam)
    {
        $data = $request->validate([
            'question_ids' => ['required', 'array', 'min:1'],
            'question_ids.*' => ['integer', 'exists:questions,id'],
        ]);

        foreach ($data['question_ids'] as $id) {
            $exam->examQuestions()->firstOrCreate(
                ['question_id' => $id],
                ['position' => $exam->examQuestions()->count()]
            );
        }

        return response()->json(['exam' => $exam->fresh()->load('questions')]);
    }

    public function publish(Request $request, Exam $exam)
    {
        if ($exam->questions()->count() === 0) {
            return response()->json(['message' => 'Add at least one question.', 'code' => 'exam_empty'], 422);
        }

        $exam->update(['status' => 'published']);
        $this->audit->log('exam.published', $exam, [], ['status' => 'published'], $request);

        return response()->json(['exam' => $exam->fresh()]);
    }

    public function attempts(Exam $exam)
    {
        $attempts = $exam->attempts()->with('student:id,name,email')->orderByDesc('id')->get();

        return response()->json([
            'exam' => $exam->only(['id', 'title', 'pass_mark', 'duration_minutes']),
            'attempts' => $attempts,
            'statistics' => [
                'count' => $attempts->count(),
                'average_score' => round((float) $attempts->avg('score'), 2),
                'passed' => $attempts->where('passed', true)->count(),
                'needs_review' => $attempts->where('status', 'submitted')->count(),
            ],
        ]);
    }

    /**
     * Manual grading for essay / short answer questions.
     */
    public function gradeAnswer(Request $request, ExamAnswer $answer)
    {
        $data = $request->validate([
            'points_awarded' => ['required', 'numeric', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $answer->update([
            'points_awarded' => $data['points_awarded'],
            'feedback' => $data['feedback'] ?? null,
            'is_correct' => $data['points_awarded'] > 0,
            'graded_by' => $request->user()->id,
            'graded_at' => now(),
        ]);

        $attempt = $answer->attempt()->withoutGlobalScopes()->first();
        $pending = $attempt->answers()->whereNull('graded_at')->count();

        $attempt->score = (float) $attempt->answers()->sum('points_awarded');
        $attempt->status = $pending === 0 ? 'graded' : 'submitted';
        $attempt->passed = $pending === 0 ? $attempt->score >= (float) $attempt->exam->pass_mark : null;
        $attempt->save();

        $this->audit->log('exam.answer_graded', $answer, [], $data, $request);

        return response()->json(['answer' => $answer->fresh(), 'attempt' => $attempt->fresh()]);
    }

    public function questions(Request $request)
    {
        $query = Question::query();

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($bank = $request->query('bank_id')) {
            $query->where('question_bank_id', $bank);
        }

        return response()->json($query->orderByDesc('id')->paginate(50));
    }

    public function storeQuestion(Request $request)
    {
        $data = $request->validate([
            'question_bank_id' => ['nullable', 'exists:question_banks,id'],
            'type' => ['required', 'in:mcq,multiple_select,true_false,short_answer,essay,matching,fill_blank,ordering,image,audio'],
            'prompt' => ['required', 'string'],
            'options' => ['nullable', 'array'],
            'correct' => ['nullable', 'array'],
            'explanation' => ['nullable', 'string'],
            'difficulty' => ['nullable', 'in:easy,medium,hard'],
            'topic' => ['nullable', 'string', 'max:120'],
            'tags' => ['nullable', 'array'],
            'points' => ['nullable', 'numeric', 'min:0'],
            'media_path' => ['nullable', 'string'],
        ]);

        $question = Question::create($data + ['points' => $data['points'] ?? 1]);

        return response()->json(['question' => $question], 201);
    }

    public function banks()
    {
        return response()->json(['banks' => QuestionBank::withCount('questions')->get()]);
    }

    public function storeBank(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
        ]);

        return response()->json(['bank' => QuestionBank::create($data + ['created_by' => $request->user()->id])], 201);
    }
}
