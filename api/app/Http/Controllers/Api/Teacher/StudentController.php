<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Student;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function index(Request $request)
    {
        $query = Student::query();

        if ($search = $request->query('search')) {
            $query->where(fn ($q) => $q->where('name', 'ilike', "%{$search}%")
                ->orWhere('email', 'ilike', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->orderByDesc('id')->paginate(25));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'grade_level' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'create_account' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        $student = DB::transaction(function () use ($data) {
            $user = null;

            if (! empty($data['email']) && ($data['create_account'] ?? false)) {
                $user = User::firstOrCreate(
                    ['email' => $data['email']],
                    [
                        'name' => $data['name'],
                        'phone' => $data['phone'] ?? null,
                        'password' => $data['password'] ?? Str::random(16),
                    ]
                );

                $role = Role::firstOrCreate(
                    ['name' => 'student', 'scope' => 'tenant'],
                    ['label_en' => 'Student', 'label_ar' => 'طالب']
                );
                $user->roles()->syncWithoutDetaching([$role->id => ['tenant_id' => null]]);
            }

            $student = Student::create([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'grade_level' => $data['grade_level'] ?? null,
                'notes' => $data['notes'] ?? null,
                'user_id' => $user?->id,
                'code' => 'STU-'.Str::upper(Str::random(6)),
                'status' => 'active',
            ]);

            if ($user) {
                TenantMembership::updateOrCreate(
                    ['tenant_id' => $student->tenant_id, 'user_id' => $user->id],
                    ['role' => 'student', 'status' => 'active', 'joined_at' => now()]
                );
            }

            return $student;
        });

        $this->audit->log('student.created', $student, [], $student->toArray(), $request);

        return response()->json(['student' => $student], 201);
    }

    public function show(Student $student)
    {
        return response()->json([
            'student' => $student,
            'enrollments' => $student->user_id
                ? \App\Models\CourseEnrollment::where('student_user_id', $student->user_id)->with('course:id,title')->get()
                : [],
            'attendance' => $student->user_id
                ? \App\Models\AttendanceRecord::where('student_user_id', $student->user_id)->orderByDesc('date')->limit(30)->get()
                : [],
            'invoices' => $student->user_id
                ? \App\Models\Invoice::where('student_user_id', $student->user_id)->orderByDesc('id')->limit(20)->get()
                : [],
        ]);
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'grade_level' => ['sometimes', 'nullable', 'string', 'max:60'],
            'status' => ['sometimes', 'in:active,suspended,archived'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $before = $student->only(array_keys($data));
        $student->update($data);
        $this->audit->log('student.updated', $student, $before, $data, $request);

        return response()->json(['student' => $student->fresh()]);
    }

    public function destroy(Request $request, Student $student)
    {
        $student->update(['status' => 'archived']);
        $student->delete();
        $this->audit->log('student.archived', $student, [], ['status' => 'archived'], $request);

        return response()->json(['status' => 'archived']);
    }

    /**
     * CSV import with a validation report before anything is committed.
     * Expected columns: name,email,phone,grade_level
     */
    public function import(Request $request)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'commit' => ['nullable', 'boolean'],
        ]);

        $handle = fopen($data['file']->getRealPath(), 'r');
        $header = fgetcsv($handle) ?: [];
        $rows = [];
        $errors = [];
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if (count($row) !== count($header)) {
                $errors[] = ['line' => $line, 'error' => 'column_count'];
                continue;
            }
            $record = array_combine($header, $row);
            if (empty($record['name'])) {
                $errors[] = ['line' => $line, 'error' => 'name_required'];
                continue;
            }
            if (! empty($record['email']) && ! filter_var($record['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = ['line' => $line, 'error' => 'invalid_email'];
                continue;
            }
            $rows[] = $record;
        }
        fclose($handle);

        if (! ($data['commit'] ?? false)) {
            return response()->json([
                'dry_run' => true,
                'valid_rows' => count($rows),
                'errors' => $errors,
                'sample' => array_slice($rows, 0, 5),
            ]);
        }

        $created = 0;
        foreach ($rows as $record) {
            Student::create([
                'name' => $record['name'],
                'email' => $record['email'] ?: null,
                'phone' => $record['phone'] ?? null,
                'grade_level' => $record['grade_level'] ?? null,
                'code' => 'STU-'.Str::upper(Str::random(6)),
                'status' => 'active',
            ]);
            $created++;
        }

        $this->audit->log('students.imported', null, [], ['created' => $created], $request);

        return response()->json(['imported' => $created, 'errors' => $errors]);
    }
}
