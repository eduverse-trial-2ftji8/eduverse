<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Support\TenantContext;

class TenantContextUsage
{
    public static function for(Tenant $tenant, string $resource): int
    {
        return TenantContext::runAs($tenant->id, function () use ($resource) {
            return match ($resource) {
                'students' => Student::count(),
                'courses' => Course::count(),
                'staff' => TenantMembership::where('tenant_id', $tenant->id)->whereIn('role', [
                    'teacher_admin', 'teacher_assistant', 'instructor', 'exam_supervisor', 'content_manager',
                ])->count(),
                default => 0,
            };
        });
    }
}
