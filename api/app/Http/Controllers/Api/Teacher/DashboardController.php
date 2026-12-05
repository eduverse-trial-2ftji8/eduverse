<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\Invoice;
use App\Models\LiveSession;
use App\Models\Student;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $tenant = TenantContext::tenant();
        $today = now()->toDateString();

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'plan' => $tenant->subscription?->plan?->only(['code', 'name_en', 'name_ar', 'limits']),
                'subscription_status' => $tenant->subscription?->status,
            ],
            'students' => [
                'total' => Student::count(),
                'active' => Student::where('status', 'active')->count(),
                'new_this_month' => Student::where('created_at', '>=', now()->startOfMonth())->count(),
            ],
            'attendance_today' => [
                'present' => AttendanceRecord::whereDate('date', $today)->where('status', 'present')->count(),
                'absent' => AttendanceRecord::whereDate('date', $today)->where('status', 'absent')->count(),
            ],
            'courses' => [
                'total' => Course::count(),
                'published' => Course::where('status', 'published')->count(),
            ],
            'enrollments' => CourseEnrollment::where('status', 'active')->count(),
            'upcoming_sessions' => LiveSession::where('starts_at', '>=', now())
                ->orderBy('starts_at')->limit(5)
                ->get(['id', 'title', 'starts_at', 'provider', 'join_url']),
            'upcoming_exams' => Exam::where('starts_at', '>=', now())->orderBy('starts_at')->limit(5)
                ->get(['id', 'title', 'starts_at', 'status']),
            'finance' => [
                'unpaid_invoices' => Invoice::where('status', 'unpaid')->count(),
                'monthly_revenue' => (float) Invoice::where('status', 'paid')
                    ->where('paid_at', '>=', now()->startOfMonth())->sum('total'),
                'available_balance' => (float) (\App\Models\TeacherBalance::first()?->available ?? 0),
                'currency' => $tenant->currency,
            ],
            'recent_activity' => \App\Models\PlatformAuditLog::where('tenant_id', $tenant->id)
                ->orderByDesc('id')->limit(10)->get(['action', 'created_at', 'actor_id']),
        ]);
    }
}
