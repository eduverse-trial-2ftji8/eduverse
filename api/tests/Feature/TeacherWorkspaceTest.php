<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_teacher_creates_a_student(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $response = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/students', [
                'name' => 'محمود سيد',
                'email' => 'mahmoud@student.test',
                'phone' => '01000000000',
                'grade_level' => 'الثالث الثانوي',
            ])->assertCreated();

        $response->assertJsonPath('student.name', 'محمود سيد');
        $this->assertDatabaseHas('students', ['email' => 'mahmoud@student.test', 'tenant_id' => $tenant->id]);
    }

    public function test_a_course_cannot_be_published_without_a_published_lesson(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $course = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses', ['title' => 'Algebra', 'price' => 500])
            ->assertCreated()
            ->json('course');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses/'.$course['id'].'/publish')
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_published_lessons');
    }

    public function test_a_teacher_builds_a_course_with_lessons_and_publishes_it(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $course = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses', ['title' => 'Algebra', 'price' => 500])
            ->json('course');

        $section = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses/'.$course['id'].'/sections', ['title' => 'Unit 1'])
            ->assertCreated()->json('section');

        $lesson = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses/'.$course['id'].'/lessons', [
                'title' => 'First lesson',
                'type' => 'text',
                'section_id' => $section['id'],
                'content' => 'Lesson body',
                'status' => 'published',
            ])->assertCreated()->json('lesson');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/lessons/'.$lesson['id'].'/resources', [
                'type' => 'link',
                'title' => 'Worksheet',
                'url' => 'https://example.com/worksheet.pdf',
            ])->assertCreated();

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses/'.$course['id'].'/publish')
            ->assertOk()
            ->assertJsonPath('course.status', 'published');
    }

    public function test_a_teacher_creates_an_exam_with_questions_and_publishes_it(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $bank = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/question-banks', ['name' => 'Bank 1'])
            ->assertCreated()->json('bank');

        $question = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/questions', [
                'question_bank_id' => $bank['id'],
                'type' => 'mcq',
                'prompt' => '2 + 2 = ?',
                'options' => ['3', '4'],
                'correct' => ['value' => '4'],
                'points' => 5,
            ])->assertCreated()->json('question');

        $exam = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/exams', [
                'title' => 'Quiz 1',
                'question_ids' => [$question['id']],
                'duration_minutes' => 30,
                'pass_mark' => 50,
            ])->assertCreated()->json('exam');

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/exams/'.$exam['id'].'/publish')
            ->assertOk()
            ->assertJsonPath('exam.status', 'published');
    }

    public function test_attendance_is_recorded_once_per_student_per_day(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@teacher.test');

        $group = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/groups', ['name' => 'Group A', 'capacity' => 20])
            ->assertCreated()->json('group');

        $payload = [
            'group_id' => $group['id'],
            'date' => now()->toDateString(),
            'records' => [
                ['student_user_id' => $student->id, 'status' => 'present'],
            ],
        ];

        $this->actingAsTenant($owner, $tenant)->postJson('/api/v1/teacher/attendance', $payload)->assertOk();
        $this->actingAsTenant($owner, $tenant)->postJson('/api/v1/teacher/attendance', $payload)->assertOk();

        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_a_teacher_invites_staff_and_the_invitation_is_listed(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $response = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/staff/invite', [
                'email' => 'assistant@teacher.test',
                'role' => 'teacher_assistant',
            ])->assertCreated();

        $this->assertNotEmpty($response->json('accept_path'));
        $this->assertDatabaseHas('invitations', ['email' => 'assistant@teacher.test', 'tenant_id' => $tenant->id]);
    }

    public function test_teacher_dashboard_returns_real_counts(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $this->makeStudent($tenant, 'Learner One', 'one@teacher.test');
        $this->makeStudent($tenant, 'Learner Two', 'two@teacher.test');

        $response = $this->actingAsTenant($owner, $tenant)
            ->getJson('/api/v1/teacher/dashboard')
            ->assertOk();

        $response->assertJsonPath('students.total', 2);
        $response->assertJsonPath('tenant.slug', 'academy');
    }
}
