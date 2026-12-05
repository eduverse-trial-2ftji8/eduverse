<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'students.view' => ['View students', 'عرض الطلاب', 'students'],
            'students.manage' => ['Manage students', 'إدارة الطلاب', 'students'],
            'courses.view' => ['View courses', 'عرض الكورسات', 'courses'],
            'courses.manage' => ['Manage courses and lessons', 'إدارة الكورسات والدروس', 'courses'],
            'exams.view' => ['View exams and results', 'عرض الامتحانات والنتائج', 'exams'],
            'exams.manage' => ['Create and publish exams', 'إنشاء الامتحانات', 'exams'],
            'exams.grade' => ['Grade exam answers', 'تصحيح الامتحانات', 'exams'],
            'groups.manage' => ['Manage groups', 'إدارة المجموعات', 'classes'],
            'attendance.manage' => ['Record attendance', 'تسجيل الحضور', 'classes'],
            'sessions.manage' => ['Schedule live sessions', 'جدولة الحصص المباشرة', 'classes'],
            'staff.manage' => ['Invite and manage staff', 'إدارة فريق العمل', 'staff'],
            'branding.manage' => ['Manage branding and site', 'إدارة الهوية والموقع', 'branding'],
            'announcements.manage' => ['Publish announcements', 'نشر الإعلانات', 'communication'],
            'leads.manage' => ['Manage leads and inquiries', 'إدارة العملاء المحتملين', 'crm'],
            'finance.view' => ['View finance', 'عرض المالية', 'finance'],
            'finance.manage' => ['Manage invoices and refunds', 'إدارة الفواتير والاسترداد', 'finance'],
            'reports.view' => ['View reports', 'عرض التقارير', 'reports'],
        ];

        foreach ($permissions as $name => [$en, $ar, $group]) {
            Permission::updateOrCreate(['name' => $name], ['label_en' => $en, 'label_ar' => $ar, 'group' => $group]);
        }

        $all = array_keys($permissions);

        $roles = [
            'super_admin' => ['platform', 'Super Admin', 'مدير المنصة الأعلى', $all],
            'platform_admin' => ['platform', 'Platform Admin', 'مدير المنصة', $all],
            'finance_admin' => ['platform', 'Finance Admin', 'مدير مالي', ['finance.view', 'finance.manage', 'reports.view']],
            'support_admin' => ['platform', 'Support Admin', 'دعم فني', ['students.view', 'reports.view']],
            'content_moderator' => ['platform', 'Content Moderator', 'مراجع محتوى', ['courses.view', 'exams.view']],
            'security_auditor' => ['platform', 'Security Auditor', 'مراجع أمني', ['reports.view']],
            'teacher_owner' => ['tenant', 'Teacher Owner', 'صاحب المنصة التعليمية', $all],
            'teacher_admin' => ['tenant', 'Teacher Admin', 'مدير المنصة التعليمية', $all],
            'instructor' => ['tenant', 'Instructor', 'مدرس', ['students.view', 'courses.view', 'courses.manage', 'exams.view', 'exams.manage', 'exams.grade', 'groups.manage', 'attendance.manage', 'sessions.manage', 'reports.view']],
            'teacher_assistant' => ['tenant', 'Teaching Assistant', 'مساعد تدريس', ['students.view', 'attendance.manage', 'exams.grade']],
            'exam_supervisor' => ['tenant', 'Exam Supervisor', 'مراقب امتحانات', ['exams.view', 'exams.grade']],
            'content_manager' => ['tenant', 'Content Manager', 'مدير محتوى', ['courses.view', 'courses.manage']],
            'finance_manager' => ['tenant', 'Finance Manager', 'مدير مالي', ['students.view', 'finance.view', 'finance.manage', 'reports.view']],
            'support_agent' => ['tenant', 'Support Agent', 'دعم فني', ['students.view']],
            'student' => ['tenant', 'Student', 'طالب', []],
            'parent' => ['tenant', 'Parent', 'ولي أمر', []],
        ];

        foreach ($roles as $name => [$scope, $en, $ar, $perms]) {
            $role = Role::updateOrCreate(
                ['name' => $name, 'scope' => $scope],
                ['label_en' => $en, 'label_ar' => $ar, 'is_system' => true]
            );
            $role->permissions()->sync(Permission::whereIn('name', $perms)->pluck('id'));
        }
    }
}
