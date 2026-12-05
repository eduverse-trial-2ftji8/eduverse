<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\AuditLogger;
use App\Services\Pdf\PdfService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function __construct(protected PdfService $pdf, protected AuditLogger $audit) {}

    public function assignments(Request $request)
    {
        $query = Assignment::query()->with('course:id,title')->withCount('submissions')->orderByDesc('id');

        if ($request->query('course_id')) {
            $query->where('course_id', $request->query('course_id'));
        }

        return response()->json($query->paginate(25));
    }

    public function storeAssignment(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'instructions' => ['nullable', 'string'],
            'due_at' => ['nullable', 'date'],
            'max_points' => ['nullable', 'numeric', 'min:0'],
            'allow_late' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:draft,published,closed'],
        ]);

        $assignment = Assignment::create($data + [
            'created_by' => $request->user()->id,
            'status' => $data['status'] ?? 'draft',
        ]);

        return response()->json(['assignment' => $assignment], 201);
    }

    public function submissions(Assignment $assignment)
    {
        return response()->json([
            'assignment' => $assignment->only(['id', 'title', 'max_points', 'due_at']),
            'submissions' => AssignmentSubmission::where('assignment_id', $assignment->id)
                ->with('student:id,name,email')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function gradeSubmission(Request $request, AssignmentSubmission $submission)
    {
        $data = $request->validate([
            'score' => ['required', 'numeric', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:4000'],
        ]);

        $submission->update([
            'score' => $data['score'],
            'feedback' => $data['feedback'] ?? null,
            'status' => 'graded',
            'graded_by' => $request->user()->id,
            'graded_at' => now(),
        ]);

        return response()->json(['submission' => $submission->fresh()]);
    }

    public function invoicePdf(Invoice $invoice)
    {
        $bytes = $this->pdf->invoice($invoice, TenantContext::tenant());

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$invoice->number.'.pdf"',
        ]);
    }

    public function financePdf(Request $request)
    {
        $tenant = TenantContext::tenant();
        $from = $request->query('from') ? Carbon::parse($request->query('from')) : Carbon::now()->subMonths(5)->startOfMonth();
        $to = $request->query('to') ? Carbon::parse($request->query('to')) : Carbon::now();

        $months = Invoice::query()
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->get()
            ->groupBy(fn (Invoice $invoice) => $invoice->paid_at?->format('Y-m'))
            ->map(fn ($group, $month) => ['month' => $month, 'revenue' => (float) $group->sum('total')])
            ->values()
            ->all();

        $summary = [
            'lines' => [
                ['label' => 'إجمالي الإيراد / Revenue', 'value' => number_format((float) collect($months)->sum('revenue'), 2).' '.$tenant?->currency],
                ['label' => 'عدد الفواتير المدفوعة / Paid invoices', 'value' => (string) Invoice::where('status', 'paid')->whereBetween('paid_at', [$from, $to])->count()],
                ['label' => 'الفترة / Period', 'value' => $from->toDateString().' - '.$to->toDateString()],
            ],
            'months' => $months,
        ];

        $bytes = $this->pdf->financeReport($tenant, $summary, $from->format('Y-m').' .. '.$to->format('Y-m'));

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="finance-report.pdf"',
        ]);
    }

    public function aiUsage(Request $request)
    {
        $months = AiUsage::query()
            ->when($request->query('from'), fn ($query, $from) => $query->where('created_at', '>=', $from))
            ->get()
            ->groupBy(fn (AiUsage $usage) => $usage->created_at?->format('Y-m'))
            ->map(fn ($group, $month) => [
                'month' => $month,
                'requests' => $group->count(),
                'prompt_tokens' => (int) $group->sum('prompt_tokens'),
                'completion_tokens' => (int) $group->sum('completion_tokens'),
                'cost' => round((float) $group->sum('cost'), 4),
            ])
            ->values();

        return response()->json([
            'usage' => $months,
            'totals' => [
                'requests' => AiUsage::count(),
                'tokens' => (int) AiUsage::sum('prompt_tokens') + (int) AiUsage::sum('completion_tokens'),
                'cost' => round((float) AiUsage::sum('cost'), 4),
            ],
        ]);
    }

    public function overview()
    {
        $from = Carbon::now()->subMonths(5)->startOfMonth();

        $invoices = Invoice::query()
            ->where('status', 'paid')
            ->where('paid_at', '>=', $from)
            ->get()
            ->groupBy(fn (Invoice $invoice) => $invoice->paid_at?->format('Y-m'));

        $enrollments = \App\Models\CourseEnrollment::query()
            ->where('created_at', '>=', $from)
            ->get()
            ->groupBy(fn ($row) => $row->created_at?->format('Y-m'));

        $months = collect(range(0, 5))
            ->map(function (int $offset) use ($from, $invoices, $enrollments) {
                $key = $from->copy()->addMonths($offset)->format('Y-m');

                return [
                    'month' => $key,
                    'revenue' => round((float) ($invoices[$key] ?? collect())->sum('total'), 2),
                    'enrollments' => (int) ($enrollments[$key] ?? collect())->count(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'months' => $months,
            'courses_by_status' => \App\Models\Course::query()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'students_by_status' => \App\Models\Student::query()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'ai_usage' => [
                'requests' => AiUsage::count(),
                'tokens' => (int) AiUsage::sum('prompt_tokens') + (int) AiUsage::sum('completion_tokens'),
            ],
        ]);
    }
}
