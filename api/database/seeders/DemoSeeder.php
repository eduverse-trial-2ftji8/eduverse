<?php

namespace Database\Seeders;

use App\Models\AcademicLevel;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Certificate;
use App\Models\Coupon;
use App\Models\LearningPath;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\Role;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubscriptionPlan;
use App\Models\TeacherProfile;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantMembership;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // When a real admin is configured (ADMIN_EMAIL), do not create the demo super admin.
        if (! env('ADMIN_EMAIL')) {
            $super = User::updateOrCreate(
                ['email' => 'admin@eduverse.test'],
                ['name' => 'Platform Owner', 'password' => config('eduverse.demo_password'), 'is_platform_staff' => true, 'email_verified_at' => now()]
            );
            $superRole = Role::where('name', 'super_admin')->where('scope', 'platform')->first();
            if ($superRole) {
                $super->roles()->syncWithoutDetaching([$superRole->id => ['tenant_id' => null]]);
            }
        }

        $teacher = User::updateOrCreate(
            ['email' => 'teacher@eduverse.test'],
            ['name' => 'أ. محمد عبد الله', 'password' => config('eduverse.demo_password'), 'email_verified_at' => now()]
        );

        $tenant = Tenant::updateOrCreate(
            ['slug' => 'alnoor'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'أكاديمية النور',
                'display_name' => 'أكاديمية النور التعليمية',
                'owner_id' => $teacher->id,
                'status' => 'active',
                'email' => 'teacher@eduverse.test',
                'currency' => 'EGP',
            ]
        );

        // Bind the tenant before creating any tenant-owned row (memberships,
        // subscriptions, branding) so the global scope and the creating hook
        // resolve the right tenant.
        TenantContext::set($tenant);

        TeacherProfile::updateOrCreate(['user_id' => $teacher->id], ['title' => 'مدرس رياضيات', 'bio' => 'خبرة 12 سنة في تدريس الرياضيات.']);

        $ownerRole = Role::where('name', 'teacher_owner')->where('scope', 'tenant')->first();
        TenantMembership::updateOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $teacher->id],
            ['role' => 'teacher_owner', 'status' => 'active', 'joined_at' => now()]
        );
        if ($ownerRole) {
            $teacher->roles()->syncWithoutDetaching([$ownerRole->id => ['tenant_id' => $tenant->id]]);
        }

        $plan = SubscriptionPlan::where('code', 'professional')->first();
        TenantSubscription::updateOrCreate(
            ['tenant_id' => $tenant->id],
            ['plan_id' => $plan->id, 'status' => 'active', 'billing_cycle' => 'monthly', 'price' => $plan->price_monthly,
             'currency' => 'EGP', 'starts_at' => now()->subMonth(), 'ends_at' => now()->addMonth()]
        );

        TenantBranding::updateOrCreate(
            ['tenant_id' => $tenant->id],
            ['primary_color' => '#0f766e', 'secondary_color' => '#0f172a', 'bio' => 'منصة أكاديمية النور لتعليم الرياضيات.', 'seo' => ['title' => 'أكاديمية النور']]
        );

        TenantContext::runAs($tenant->id, function () use ($tenant, $teacher) {
            $subject = Subject::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'الرياضيات']);
            $level = AcademicLevel::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'الثالث الثانوي'], ['sort_order' => 12]);

            $course = Course::updateOrCreate(
                ['tenant_id' => $tenant->id, 'slug' => 'calculus-3rd-secondary'],
                ['subject_id' => $subject->id, 'level_id' => $level->id, 'title' => 'التفاضل والتكامل — الثالث الثانوي',
                 'description' => 'منهج كامل للتفاضل والتكامل مع تمارين وامتحانات.', 'price' => 750, 'currency' => 'EGP',
                 'status' => 'published', 'published_at' => now(), 'is_public' => true, 'created_by' => $teacher->id]
            );

            $section = CourseSection::firstOrCreate(['course_id' => $course->id, 'title' => 'الوحدة الأولى: النهايات'], ['position' => 1]);

            Lesson::updateOrCreate(
                ['course_id' => $course->id, 'title' => 'مقدمة في النهايات'],
                ['section_id' => $section->id, 'type' => 'text', 'status' => 'published', 'is_free' => true, 'position' => 1, 'duration_seconds' => 900,
                 'content' => 'النهاية هي القيمة التي يقترب منها التابع عند اقتراب المتغير من قيمة معينة. نستخدم التعويض المباشر أولًا، ثم التحليل، ثم الضرب في المرافق.']
            );

            Lesson::updateOrCreate(
                ['course_id' => $course->id, 'title' => 'تمارين محلولة على النهايات'],
                ['section_id' => $section->id, 'type' => 'text', 'status' => 'published', 'is_free' => false, 'position' => 2, 'duration_seconds' => 1200,
                 'content' => 'مثال: أوجد نهاية (س² - 4)/(س - 2) عندما س تقترب من 2. الحل: التحليل إلى (س-2)(س+2) ثم الاختصار، والناتج 4.']
            );

            $group = Group::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'مجموعة السبت 6 مساءً'],
                ['subject_id' => $subject->id, 'level_id' => $level->id, 'instructor_id' => $teacher->id, 'capacity' => 30, 'status' => 'active', 'schedule' => ['day' => 'saturday', 'time' => '18:00']]
            );

            $studentRole = Role::where('name', 'student')->where('scope', 'tenant')->first();

            foreach ([['سارة أحمد', 'sara@eduverse.test'], ['يوسف حسن', 'youssef@eduverse.test']] as $i => [$name, $email]) {
                $studentUser = User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => config('eduverse.demo_password'), 'email_verified_at' => now()]);
                if ($studentRole) {
                    $studentUser->roles()->syncWithoutDetaching([$studentRole->id => ['tenant_id' => null]]);
                }

                TenantMembership::updateOrCreate(
                    ['tenant_id' => $tenant->id, 'user_id' => $studentUser->id],
                    ['role' => 'student', 'status' => 'active', 'joined_at' => now()]
                );

                Student::updateOrCreate(
                    ['tenant_id' => $tenant->id, 'email' => $email],
                    ['user_id' => $studentUser->id, 'name' => $name, 'code' => 'STU-DEMO'.$i, 'status' => 'active', 'grade_level' => 'الثالث الثانوي']
                );

                \App\Models\GroupMembership::firstOrCreate(
                    ['group_id' => $group->id, 'student_user_id' => $studentUser->id],
                    ['tenant_id' => $tenant->id, 'status' => 'active', 'joined_at' => now()]
                );

                if ($i === 0) {
                    \App\Models\CourseEnrollment::updateOrCreate(
                        ['tenant_id' => $tenant->id, 'course_id' => $course->id, 'student_user_id' => $studentUser->id],
                        ['status' => 'active', 'enrolled_at' => now()->subDays(10), 'progress_percent' => 50]
                    );
                    Invoice::updateOrCreate(
                        ['tenant_id' => $tenant->id, 'number' => 'INV-DEMO-0001'],
                        ['student_user_id' => $studentUser->id, 'course_id' => $course->id, 'subtotal' => 750, 'total' => 750,
                         'currency' => 'EGP', 'status' => 'paid', 'issued_at' => now()->subDays(10), 'paid_at' => now()->subDays(9)]
                    );
                } else {
                    Invoice::updateOrCreate(
                        ['tenant_id' => $tenant->id, 'number' => 'INV-DEMO-0002'],
                        ['student_user_id' => $studentUser->id, 'course_id' => $course->id, 'subtotal' => 750, 'total' => 750,
                         'currency' => 'EGP', 'status' => 'unpaid', 'issued_at' => now()->subDays(2), 'due_at' => now()->addDays(3)]
                    );
                }
            }

            $bank = \App\Models\QuestionBank::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'بنك أسئلة النهايات'], ['subject_id' => $subject->id, 'created_by' => $teacher->id]);

            $q1 = Question::updateOrCreate(
                ['tenant_id' => $tenant->id, 'prompt' => 'ما قيمة نهاية (س²-4)/(س-2) عند س=2؟'],
                ['question_bank_id' => $bank->id, 'type' => 'mcq', 'options' => ['2', '4', '0', 'غير موجودة'], 'correct' => ['value' => '4'],
                 'points' => 2, 'difficulty' => 'easy', 'topic' => 'النهايات']
            );
            $q2 = Question::updateOrCreate(
                ['tenant_id' => $tenant->id, 'prompt' => 'اشرح خطوات إيجاد النهاية بالضرب في المرافق.'],
                ['question_bank_id' => $bank->id, 'type' => 'essay', 'options' => null, 'correct' => null, 'points' => 3, 'difficulty' => 'hard', 'topic' => 'النهايات']
            );

            $exam = Exam::updateOrCreate(
                ['tenant_id' => $tenant->id, 'title' => 'اختبار النهايات — الوحدة الأولى'],
                ['course_id' => $course->id, 'group_id' => $group->id, 'duration_minutes' => 45, 'starts_at' => now()->subDay(),
                 'ends_at' => now()->addMonth(), 'attempt_limit' => 2, 'pass_mark' => 50, 'status' => 'published', 'created_by' => $teacher->id]
            );

            foreach ([$q1, $q2] as $i => $q) {
                \App\Models\ExamQuestion::updateOrCreate(
                    ['exam_id' => $exam->id, 'question_id' => $q->id],
                    ['tenant_id' => $tenant->id, 'position' => $i, 'points' => $q->points]
                );
            }

            $source = \App\Models\KnowledgeSource::updateOrCreate(
                ['tenant_id' => $tenant->id, 'title' => 'ملخص النهايات'],
                ['course_id' => $course->id, 'type' => 'text', 'status' => 'ready', 'created_by' => $teacher->id,
                 'content' => "النهاية هي القيمة التي يقترب منها التابع.\n\nعند التعويض المباشر ينتج صفر على صفر نستخدم التحليل أو الضرب في المرافق.\n\nمثال: نهاية (س²-4)/(س-2) عند س=2 تساوي 4."]
            );

            if ($source->chunks()->count() === 0) {
                foreach (preg_split('/\n\s*\n/u', $source->content) as $i => $paragraph) {
                    \App\Models\DocumentChunk::create([
                        'tenant_id' => $tenant->id,
                        'knowledge_source_id' => $source->id,
                        'position' => $i,
                        'content' => trim($paragraph),
                        'tokens' => (int) ceil(mb_strlen($paragraph) / 4),
                    ]);
                }
            }
        });
        TenantContext::runAs($tenant->id, function () use ($tenant, $teacher) {
            $course = Course::where('tenant_id', $tenant->id)->where('slug', 'calculus-3rd-secondary')->first();
            $sara = User::where('email', 'sara@eduverse.test')->first();

            if (! $course || ! $sara) {
                return;
            }

            Assignment::updateOrCreate(
                ['tenant_id' => $tenant->id, 'course_id' => $course->id, 'title' => 'واجب النهايات — تمارين 1'],
                ['instructions' => 'حل تمارين 1 إلى 10 من الوحدة الأولى وارفع صورة الحل.', 'due_at' => now()->addDays(7),
                 'max_points' => 20, 'allow_late' => true, 'status' => 'published', 'created_by' => $teacher->id]
            );

            Certificate::updateOrCreate(
                ['serial' => 'EDU-DEMO-0001'],
                ['tenant_id' => $tenant->id, 'course_id' => $course->id, 'student_user_id' => $sara->id,
                 'issued_at' => now()->subDays(10), 'meta' => ['grade' => 'A']]
            );

            LearningPath::updateOrCreate(
                ['tenant_id' => $tenant->id, 'title' => 'مسار التفاضل الكامل'],
                ['course_ids' => [$course->id]]
            );

            Coupon::updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => 'WELCOME20'],
                ['type' => 'percent', 'value' => 20, 'max_uses' => 100, 'is_active' => true, 'expires_at' => now()->addMonths(3)]
            );

            $ticket = SupportTicket::updateOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $sara->id, 'subject' => 'مشكلة في تحميل فيديو الدرس'],
                ['category' => 'technical', 'priority' => 'normal', 'status' => 'open']
            );

            if ($ticket->messages()->count() === 0) {
                SupportMessage::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $sara->id,
                    'body' => 'الفيديو بيقف عند الدقيقة الخامسة، جربت متصفح تاني ونفس المشكلة.',
                ]);
            }

            Announcement::updateOrCreate(
                ['tenant_id' => $tenant->id, 'title' => 'مراجعة عامة قبل الامتحان'],
                ['body' => '<p>مراجعة شاملة يوم الخميس الساعة 7 مساءً على المنصة. الحضور مهم.</p>',
                 'audience' => 'all', 'published_at' => now(), 'created_by' => $teacher->id]
            );
        });
    }
}
