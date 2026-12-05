<?php

use App\Http\Controllers\Api\Admin\AdminController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Parent\ParentController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PublicSite\PublicSiteController;
use App\Http\Controllers\Api\Student\StudentController;
use App\Http\Controllers\Api\Teacher\CourseController;
use App\Http\Controllers\Api\Teacher\DashboardController;
use App\Http\Controllers\Api\Teacher\ExamController;
use App\Http\Controllers\Api\Teacher\FinanceController;
use App\Http\Controllers\Api\Teacher\OperationsController;
use App\Http\Controllers\Api\Teacher\StudentController as TeacherStudentController;
use App\Http\Controllers\Api\VideoController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\Teacher\CertificateController;
use App\Http\Controllers\Api\Teacher\CouponController;
use App\Http\Controllers\Api\Teacher\LearningPathController;
use App\Http\Controllers\Api\Teacher\SupportController;
use App\Http\Controllers\Api\Teacher\ReportController;
use App\Http\Controllers\Api\Student\StudentPortalController;
use App\Http\Controllers\Api\Auth\TwoFactorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| EDUVERSE API v1
|--------------------------------------------------------------------------
| Public routes are rate limited; tenant routes require a Sanctum token and
| an active membership in the tenant selected by the X-Tenant header.
*/

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'app' => config('app.name'),
    'time' => now()->toIso8601String(),
]));

// Public site / white-label
Route::get('/public/{tenant}', [PublicSiteController::class, 'site']);
Route::post('/public/{tenant}/leads', [PublicSiteController::class, 'lead'])->middleware('throttle:20,1');

// Auth
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:'.config('eduverse.security.login_throttle', 10).',1');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/auth/2fa/verify', [TwoFactorController::class, 'verify'])->middleware('throttle:'.config('eduverse.security.login_throttle', 10).',1');

// Provider webhooks (signature verified inside)
Route::post('/payments/webhook/{provider}', [PaymentController::class, 'webhook']);
Route::get('/payments/sandbox/{ref}/complete', [PaymentController::class, 'sandboxComplete']);
Route::get('/video/sandbox/{asset}/playlist.m3u8', [VideoController::class, 'sandbox']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::get('/auth/tenants', [AuthController::class, 'tenants']);
    Route::patch('/auth/profile', [AuthController::class, 'updateProfile']);
    Route::post('/auth/password', [AuthController::class, 'changePassword']);
    Route::post('/auth/invitations/{token}/accept', [AuthController::class, 'acceptInvitation']);
    Route::get('/payments/providers', [PaymentController::class, 'providers']);
    Route::post('/ai/ask', [AiController::class, 'ask']);
    Route::get('/ai/provider', [AiController::class, 'provider']);
});

// Platform administration
Route::middleware(['auth:sanctum', 'platform'])->prefix('admin')->group(function () {
    Route::get('/overview', [AdminController::class, 'overview']);
    Route::get('/teachers', [AdminController::class, 'teachers']);
    Route::post('/teachers', [AdminController::class, 'storeTeacher']);
    Route::get('/teachers/{tenant}', [AdminController::class, 'showTeacher']);
    Route::patch('/teachers/{tenant}', [AdminController::class, 'updateTeacher']);
    Route::post('/teachers/{tenant}/suspend', [AdminController::class, 'suspend']);
    Route::post('/teachers/{tenant}/restore', [AdminController::class, 'restore']);
    Route::post('/teachers/{tenant}/subscription', [AdminController::class, 'subscribeTenant']);
    Route::get('/plans', [AdminController::class, 'plans']);
    Route::post('/plans', [AdminController::class, 'storePlan']);
    Route::patch('/plans/{plan}', [AdminController::class, 'updatePlan']);
    Route::get('/settings', [AdminController::class, 'settings']);
    Route::put('/settings', [AdminController::class, 'updateSettings']);
    Route::get('/audit', [AdminController::class, 'audit']);
    Route::get('/finance', [AdminController::class, 'financeOverview']);
});

// Teacher workspace (tenant scoped)
Route::middleware(['auth:sanctum', 'tenant'])->prefix('teacher')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/students', [TeacherStudentController::class, 'index'])->middleware('permission:students.view');
    Route::post('/students', [TeacherStudentController::class, 'store'])
        ->middleware(['permission:students.manage', 'plan.limit:students']);
    Route::post('/students/import', [TeacherStudentController::class, 'import'])->middleware('permission:students.manage');
    Route::get('/students/{student}', [TeacherStudentController::class, 'show'])->middleware('permission:students.view');
    Route::patch('/students/{student}', [TeacherStudentController::class, 'update'])->middleware('permission:students.manage');
    Route::delete('/students/{student}', [TeacherStudentController::class, 'destroy'])->middleware('permission:students.manage');

    Route::get('/courses', [CourseController::class, 'index'])->middleware('permission:courses.view');
    Route::post('/courses', [CourseController::class, 'store'])
        ->middleware(['permission:courses.manage', 'plan.limit:courses']);
    Route::get('/courses/{course}', [CourseController::class, 'show'])->middleware('permission:courses.view');
    Route::patch('/courses/{course}', [CourseController::class, 'update'])->middleware('permission:courses.manage');
    Route::post('/courses/{course}/publish', [CourseController::class, 'publish'])->middleware('permission:courses.manage');
    Route::post('/courses/{course}/sections', [CourseController::class, 'addSection'])->middleware('permission:courses.manage');
    Route::post('/courses/{course}/lessons', [CourseController::class, 'addLesson'])->middleware('permission:courses.manage');
    Route::patch('/lessons/{lesson}', [CourseController::class, 'updateLesson'])->middleware('permission:courses.manage');
    Route::post('/lessons/{lesson}/resources', [CourseController::class, 'addResource'])->middleware('permission:courses.manage');
    Route::get('/subjects', [CourseController::class, 'subjects']);
    Route::post('/subjects', [CourseController::class, 'storeSubject'])->middleware('permission:courses.manage');

    Route::get('/exams', [ExamController::class, 'index'])->middleware('permission:exams.view');
    Route::post('/exams', [ExamController::class, 'store'])->middleware('permission:exams.manage');
    Route::post('/exams/{exam}/questions', [ExamController::class, 'addQuestions'])->middleware('permission:exams.manage');
    Route::post('/exams/{exam}/publish', [ExamController::class, 'publish'])->middleware('permission:exams.manage');
    Route::get('/exams/{exam}/attempts', [ExamController::class, 'attempts'])->middleware('permission:exams.view');
    Route::post('/answers/{answer}/grade', [ExamController::class, 'gradeAnswer'])->middleware('permission:exams.grade');
    Route::get('/questions', [ExamController::class, 'questions'])->middleware('permission:exams.view');
    Route::post('/questions', [ExamController::class, 'storeQuestion'])->middleware('permission:exams.manage');
    Route::get('/question-banks', [ExamController::class, 'banks'])->middleware('permission:exams.view');
    Route::post('/question-banks', [ExamController::class, 'storeBank'])->middleware('permission:exams.manage');

    Route::get('/groups', [OperationsController::class, 'groups'])->middleware('permission:groups.manage');
    Route::post('/groups', [OperationsController::class, 'storeGroup'])->middleware('permission:groups.manage');
    Route::post('/groups/{group}/members', [OperationsController::class, 'addGroupMember'])->middleware('permission:groups.manage');

    Route::get('/attendance', [OperationsController::class, 'attendance'])->middleware('permission:attendance.manage');
    Route::post('/attendance', [OperationsController::class, 'markAttendance'])->middleware('permission:attendance.manage');

    Route::get('/sessions', [OperationsController::class, 'sessions'])->middleware('permission:sessions.manage');
    Route::post('/sessions', [OperationsController::class, 'storeSession'])->middleware('permission:sessions.manage');

    Route::get('/staff', [OperationsController::class, 'staff'])->middleware('permission:staff.manage');
    Route::post('/staff/invite', [OperationsController::class, 'inviteStaff'])->middleware('permission:staff.manage');
    Route::delete('/staff/{user}', [OperationsController::class, 'removeStaff'])->middleware('permission:staff.manage');

    Route::get('/branding', [OperationsController::class, 'branding'])->middleware('permission:branding.manage');
    Route::put('/branding', [OperationsController::class, 'updateBranding'])->middleware('permission:branding.manage');

    Route::get('/announcements', [OperationsController::class, 'announcements'])->middleware('permission:announcements.manage');
    Route::post('/announcements', [OperationsController::class, 'storeAnnouncement'])->middleware('permission:announcements.manage');

    Route::get('/leads', [OperationsController::class, 'leads'])->middleware('permission:leads.manage');

    Route::post('/knowledge', [OperationsController::class, 'storeKnowledge'])->middleware('permission:courses.manage');

    Route::get('/invoices', [FinanceController::class, 'invoices'])->middleware('permission:finance.view');
    Route::post('/invoices', [FinanceController::class, 'storeInvoice'])->middleware('permission:finance.manage');
    Route::get('/finance/summary', [FinanceController::class, 'summary'])->middleware('permission:finance.view');
    Route::post('/payments/{payment}/refund', [PaymentController::class, 'refund'])->middleware('permission:finance.manage');

    // Media library / uploads
    Route::get('/media', [MediaController::class, 'index']);
    Route::post('/media', [MediaController::class, 'store']);
    Route::get('/media/usage', [MediaController::class, 'usage']);
    Route::get('/media/{asset}/url', [MediaController::class, 'url']);
    Route::delete('/media/{asset}', [MediaController::class, 'destroy']);
    Route::post('/branding/logo', [MediaController::class, 'uploadLogo'])->middleware('permission:branding.manage');
    Route::post('/lessons/{lesson}/resources/upload', [MediaController::class, 'uploadLessonResource'])->middleware('permission:courses.manage');

    // Meetings (Zoom / Google Meet / internal LiveKit)
    Route::get('/meetings/providers', [OperationsController::class, 'meetingProviders'])->middleware('permission:sessions.manage');
    Route::get('/integrations', [OperationsController::class, 'integrations']);
    Route::post('/sessions/{session}/meeting', [OperationsController::class, 'provisionMeeting'])->middleware('permission:sessions.manage');

    // Certificates
    Route::get('/certificates', [CertificateController::class, 'index'])->middleware('permission:reports.view');
    Route::post('/certificates', [CertificateController::class, 'store'])->middleware('permission:reports.view');
    Route::get('/certificates/{certificate}/pdf', [CertificateController::class, 'pdf'])->middleware('permission:reports.view');

    // Coupons
    Route::get('/coupons', [CouponController::class, 'index'])->middleware('permission:finance.view');
    Route::post('/coupons', [CouponController::class, 'store'])->middleware('permission:finance.manage');
    Route::patch('/coupons/{coupon}', [CouponController::class, 'update'])->middleware('permission:finance.manage');
    Route::delete('/coupons/{coupon}', [CouponController::class, 'destroy'])->middleware('permission:finance.manage');

    // Learning paths
    Route::get('/learning-paths', [LearningPathController::class, 'index'])->middleware('permission:courses.view');
    Route::post('/learning-paths', [LearningPathController::class, 'store'])->middleware('permission:courses.manage');
    Route::patch('/learning-paths/{path}', [LearningPathController::class, 'update'])->middleware('permission:courses.manage');
    Route::delete('/learning-paths/{path}', [LearningPathController::class, 'destroy'])->middleware('permission:courses.manage');

    // Support inbox
    Route::get('/support/tickets', [SupportController::class, 'index']);
    Route::get('/support/tickets/{ticket}', [SupportController::class, 'show']);
    Route::post('/support/tickets/{ticket}/reply', [SupportController::class, 'reply']);
    Route::post('/support/tickets/{ticket}/close', [SupportController::class, 'close']);

    // Assignments (teacher side)
    Route::get('/assignments', [ReportController::class, 'assignments'])->middleware('permission:courses.view');
    Route::post('/assignments', [ReportController::class, 'storeAssignment'])->middleware('permission:courses.manage');
    Route::get('/assignments/{assignment}/submissions', [ReportController::class, 'submissions'])->middleware('permission:courses.view');
    Route::post('/submissions/{submission}/grade', [ReportController::class, 'gradeSubmission'])->middleware('permission:exams.grade');

    // Reports (PDF)
    Route::get('/reports/overview', [ReportController::class, 'overview'])->middleware('permission:reports.view');
    Route::get('/reports/finance.pdf', [ReportController::class, 'financePdf'])->middleware('permission:finance.view');
    Route::get('/reports/ai-usage', [ReportController::class, 'aiUsage'])->middleware('permission:reports.view');
    Route::get('/invoices/{invoice}/pdf', [ReportController::class, 'invoicePdf'])->middleware('permission:finance.view');

    // Custom domains
    Route::get('/domains', [OperationsController::class, 'domains'])->middleware('permission:branding.manage');
    Route::post('/domains', [OperationsController::class, 'storeDomain'])->middleware('permission:branding.manage');
    Route::post('/domains/{domain}/verify', [OperationsController::class, 'verifyDomain'])->middleware('permission:branding.manage');
    Route::delete('/domains/{domain}', [OperationsController::class, 'destroyDomain'])->middleware('permission:branding.manage');
});


// Student portal (tenant scoped)
Route::middleware(['auth:sanctum', 'tenant'])->prefix('student')->group(function () {
    Route::get('/dashboard', [StudentController::class, 'dashboard']);
    Route::get('/teachers', [StudentController::class, 'teachers']);
    Route::get('/courses', [StudentController::class, 'courses']);
    Route::post('/enroll', [StudentController::class, 'enroll']);
    Route::get('/lessons/{lesson}', [StudentController::class, 'lesson']);
    Route::post('/lessons/{lesson}/progress', [StudentController::class, 'updateProgress']);
    Route::get('/exams', [StudentController::class, 'exams']);
    Route::post('/exams/{exam}/start', [StudentController::class, 'startExam']);
    Route::post('/attempts/{attempt}/submit', [StudentController::class, 'submitExam']);
    Route::get('/attempts', [StudentController::class, 'attempts']);
    Route::get('/assignments', [StudentController::class, 'assignments']);
    Route::post('/assignments/{assignment}/submit', [StudentController::class, 'submitAssignment']);
    Route::get('/invoices', [StudentController::class, 'invoices']);
    Route::post('/invoices/{invoice}/pay', [StudentController::class, 'payInvoice']);
    Route::get('/notifications', [StudentController::class, 'notifications']);
    Route::post('/notifications/{id}/read', [StudentController::class, 'markNotification']);
    Route::post('/guardians/{token}/approve', [StudentController::class, 'approveGuardian']);
    Route::get('/video/{asset}/playback', [VideoController::class, 'playback']);

    // Certificates, support, assignments, uploads
    Route::get('/certificates', [StudentPortalController::class, 'certificates']);
    Route::get('/certificates/{certificate}/pdf', [StudentPortalController::class, 'certificatePdf']);
    Route::get('/learning-paths', [StudentPortalController::class, 'learningPaths']);
    Route::post('/assignments/{assignment}/upload', [StudentPortalController::class, 'uploadSubmission']);
    Route::get('/support/tickets', [StudentPortalController::class, 'tickets']);
    Route::post('/support/tickets', [StudentPortalController::class, 'openTicket']);
    Route::post('/support/tickets/{ticket}/reply', [StudentPortalController::class, 'replyTicket']);
});


// Parent portal
Route::middleware('auth:sanctum')->prefix('parent')->group(function () {
    Route::get('/children', [ParentController::class, 'children']);
    Route::post('/children', [ParentController::class, 'linkChild']);
    Route::get('/children/{student}/progress', [ParentController::class, 'progress']);
    Route::get('/children/{student}/attendance', [ParentController::class, 'attendance']);
    Route::get('/children/{student}/invoices', [ParentController::class, 'invoices']);
});

// Shared authenticated files (tenant scoped through the X-Tenant header)
Route::middleware(['auth:sanctum', 'tenant'])->prefix('files')->group(function () {
    Route::get('/{asset}/url', [MediaController::class, 'url']);
    Route::get('/{asset}/download', [MediaController::class, 'download']);
});

// Two-factor authentication
Route::middleware('auth:sanctum')->prefix('auth/2fa')->group(function () {
    Route::get('/status', [TwoFactorController::class, 'status']);
    Route::post('/setup', [TwoFactorController::class, 'setup']);
    Route::post('/enable', [TwoFactorController::class, 'enable']);
    Route::post('/disable', [TwoFactorController::class, 'disable']);
    Route::post('/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes']);
});

// Public certificate verification
Route::get('/certificates/verify/{serial}', [CertificateController::class, 'verify']);
