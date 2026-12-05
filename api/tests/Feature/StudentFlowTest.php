<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Lesson;
use App\Models\Question;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCourse(\App\Models\Tenant $tenant, array $overrides = []): Course
    {
        return TenantContext::runAs($tenant->id, fn () => Course::create(array_merge([
            'tenant_id' => $tenant->id,
            'title' => 'Math',
            'slug' => 'math-'.uniqid(),
            'price' => 0,
            'status' => 'published',
            'published_at' => now(),
        ], $overrides)));
    }

    public function test_a_student_enrolls_in_a_free_course(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@student.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@student.test');
        $course = $this->makeCourse($tenant, ['price' => 0]);

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id])
            ->assertOk()
            ->assertJsonPath('status', 'enrolled');

        $this->assertDatabaseHas('course_enrollments', [
            'course_id' => $course->id,
            'student_user_id' => $student->id,
            'status' => 'active',
        ]);
    }

    public function test_a_paid_course_returns_a_checkout_instead_of_access(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@student.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@student.test');
        $course = $this->makeCourse($tenant, ['price' => 750]);

        $response = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/enroll', ['course_id' => $course->id])
            ->assertStatus(202);

        $response->assertJsonPath('status', 'payment_required');
        $this->assertSame(750.0, (float) $response->json('invoice.total'));
        $this->assertDatabaseMissing('course_enrollments', ['course_id' => $course->id]);
    }

    public function test_a_locked_lesson_requires_enrollment(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@student.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@student.test');
        $course = $this->makeCourse($tenant);

        $lesson = TenantContext::runAs($tenant->id, fn () => Lesson::create([
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'title' => 'Locked lesson',
            'type' => 'text',
            'content' => 'Secret',
            'status' => 'published',
            'is_free' => false,
        ]));

        $this->actingAsTenant($student, $tenant)
            ->getJson('/api/v1/student/lessons/'.$lesson->id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'not_enrolled');
    }

    public function test_completing_lessons_updates_course_progress(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@student.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@student.test');
        $course = $this->makeCourse($tenant);

        [$lesson1, $lesson2] = TenantContext::runAs($tenant->id, function () use ($tenant, $course, $student) {
            $l1 = Lesson::create(['tenant_id' => $tenant->id, 'course_id' => $course->id, 'title' => 'L1', 'type' => 'text', 'status' => 'published', 'position' => 1]);
            $l2 = Lesson::create(['tenant_id' => $tenant->id, 'course_id' => $course->id, 'title' => 'L2', 'type' => 'text', 'status' => 'published', 'position' => 2]);

            CourseEnrollment::create([
                'tenant_id' => $tenant->id,
                'course_id' => $course->id,
                'student_user_id' => $student->id,
                'status' => 'active',
                'enrolled_at' => now(),
            ]);

            return [$l1, $l2];
        });

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/lessons/'.$lesson1->id.'/progress', ['completed' => true])
            ->assertOk();

        $this->assertSame(50, (int) CourseEnrollment::withoutGlobalScopes()
            ->where('course_id', $course->id)->value('progress_percent'));

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/lessons/'.$lesson2->id.'/progress', ['completed' => true])
            ->assertOk();

        $this->assertSame(100, (int) CourseEnrollment::withoutGlobalScopes()
            ->where('course_id', $course->id)->value('progress_percent'));
    }

    public function test_an_exam_is_graded_automatically_and_essays_wait_for_review(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@student.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@student.test');
        $course = $this->makeCourse($tenant);

        [$exam, $mcq, $essay] = TenantContext::runAs($tenant->id, function () use ($tenant, $owner, $course) {
            $mcq = Question::create([
                'tenant_id' => $tenant->id, 'type' => 'mcq', 'prompt' => '2+2?',
                'options' => ['3', '4'], 'correct' => ['value' => '4'], 'points' => 4,
            ]);
            $essay = Question::create([
                'tenant_id' => $tenant->id, 'type' => 'essay', 'prompt' => 'Explain limits.', 'points' => 6,
            ]);
            $exam = Exam::create([
                'tenant_id' => $tenant->id, 'course_id' => $course->id, 'title' => 'Quiz',
                'duration_minutes' => 30, 'attempt_limit' => 2, 'pass_mark' => 50,
                'status' => 'published', 'created_by' => $owner->id,
            ]);
            foreach ([$mcq, $essay] as $i => $q) {
                ExamQuestion::create(['tenant_id' => $tenant->id, 'exam_id' => $exam->id, 'question_id' => $q->id, 'position' => $i, 'points' => $q->points]);
            }

            return [$exam, $mcq, $essay];
        });

        $attempt = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/exams/'.$exam->id.'/start')
            ->assertCreated()
            ->json('attempt');

        $result = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/attempts/'.$attempt['id'].'/submit', [
                'answers' => [
                    $mcq->id => '4',
                    $essay->id => 'A limit is the value a function approaches.',
                ],
            ])->assertOk()->json();

        $this->assertSame(4.0, (float) $result['score']);
        $this->assertCount(1, $result['needs_review']);
        $this->assertNull($result['passed']);

        // Teacher grades the essay; the attempt becomes final.
        $answerId = \App\Models\ExamAnswer::withoutGlobalScopes()
            ->where('attempt_id', $attempt['id'])->where('question_id', $essay->id)->value('id');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/answers/'.$answerId.'/grade', ['points_awarded' => 5])
            ->assertOk()
            ->assertJsonPath('attempt.status', 'graded');
    }

    public function test_a_student_cannot_submit_another_students_attempt(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@student.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@student.test');
        $other = $this->makeStudent($tenant, 'Other', 'other@student.test');
        $course = $this->makeCourse($tenant);

        [$exam] = TenantContext::runAs($tenant->id, function () use ($tenant, $course) {
            $q = Question::create(['tenant_id' => $tenant->id, 'type' => 'true_false', 'prompt' => 'Sky is blue', 'correct' => ['value' => 'true'], 'points' => 1]);
            $exam = Exam::create(['tenant_id' => $tenant->id, 'course_id' => $course->id, 'title' => 'T', 'duration_minutes' => 10, 'attempt_limit' => 1, 'pass_mark' => 50, 'status' => 'published']);
            ExamQuestion::create(['tenant_id' => $tenant->id, 'exam_id' => $exam->id, 'question_id' => $q->id, 'position' => 0, 'points' => 1]);

            return [$exam];
        });

        $attempt = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/exams/'.$exam->id.'/start')->json('attempt');

        $this->actingAsTenant($other, $tenant)
            ->postJson('/api/v1/student/attempts/'.$attempt['id'].'/submit', ['answers' => []])
            ->assertStatus(403)
            ->assertJsonPath('code', 'not_your_attempt');
    }

    public function test_attempt_limit_is_enforced(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@student.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@student.test');
        $course = $this->makeCourse($tenant);

        $exam = TenantContext::runAs($tenant->id, function () use ($tenant, $course) {
            $q = Question::create(['tenant_id' => $tenant->id, 'type' => 'true_false', 'prompt' => 'q', 'correct' => ['value' => 'true'], 'points' => 1]);
            $exam = Exam::create(['tenant_id' => $tenant->id, 'course_id' => $course->id, 'title' => 'T', 'duration_minutes' => 10, 'attempt_limit' => 1, 'pass_mark' => 50, 'status' => 'published']);
            ExamQuestion::create(['tenant_id' => $tenant->id, 'exam_id' => $exam->id, 'question_id' => $q->id, 'position' => 0, 'points' => 1]);

            return $exam;
        });

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/exams/'.$exam->id.'/start')->assertCreated();

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/exams/'.$exam->id.'/start')
            ->assertStatus(403)
            ->assertJsonPath('code', 'attempt_limit');
    }
}
