<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Models\LessonResource;
use App\Models\Subject;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CourseController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function index(Request $request)
    {
        $query = Course::query()->with('subject:id,name')->withCount('lessons', 'enrollments');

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
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'level_id' => ['nullable', 'exists:academic_levels,id'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        $course = Course::create([
            'title' => $data['title'],
            'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(5)),
            'description' => $data['description'] ?? null,
            'subject_id' => $data['subject_id'] ?? null,
            'level_id' => $data['level_id'] ?? null,
            'price' => $data['price'] ?? 0,
            'currency' => $data['currency'] ?? 'EGP',
            'is_public' => $data['is_public'] ?? true,
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        $this->audit->log('course.created', $course, [], $course->toArray(), $request);

        return response()->json(['course' => $course], 201);
    }

    public function show(Course $course)
    {
        $course->load(['sections.lessons', 'lessons.resources', 'subject', 'level']);

        return response()->json(['course' => $course]);
    }

    public function update(Request $request, Course $course)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'is_public' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:draft,scheduled,published,archived'],
            'subject_id' => ['sometimes', 'nullable', 'exists:subjects,id'],
            'level_id' => ['sometimes', 'nullable', 'exists:academic_levels,id'],
        ]);

        $before = $course->only(array_keys($data));

        if (($data['status'] ?? null) === 'published' && ! $course->published_at) {
            $data['published_at'] = now();
        }

        $course->update($data);
        $this->audit->log('course.updated', $course, $before, $data, $request);

        return response()->json(['course' => $course->fresh()]);
    }

    public function publish(Request $request, Course $course)
    {
        if ($course->lessons()->where('status', 'published')->count() === 0) {
            return response()->json([
                'message' => 'Publish at least one lesson before publishing the course.',
                'code' => 'no_published_lessons',
            ], 422);
        }

        $course->update(['status' => 'published', 'published_at' => now()]);
        $this->audit->log('course.published', $course, [], ['status' => 'published'], $request);

        return response()->json(['course' => $course->fresh()]);
    }

    public function addSection(Request $request, Course $course)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        $section = CourseSection::create([
            'course_id' => $course->id,
            'title' => $data['title'],
            'position' => $data['position'] ?? $course->sections()->count(),
        ]);

        return response()->json(['section' => $section], 201);
    }

    public function addLesson(Request $request, Course $course)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', 'in:video,text,pdf,live,quiz'],
            'section_id' => ['nullable', 'exists:course_sections,id'],
            'content' => ['nullable', 'string'],
            'video_asset_id' => ['nullable', 'exists:video_assets,id'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'is_free' => ['nullable', 'boolean'],
            'publish_at' => ['nullable', 'date'],
            'status' => ['nullable', 'in:draft,scheduled,published'],
        ]);

        $lesson = Lesson::create([
            'course_id' => $course->id,
            'section_id' => $data['section_id'] ?? null,
            'title' => $data['title'],
            'type' => $data['type'],
            'content' => $data['content'] ?? null,
            'video_asset_id' => $data['video_asset_id'] ?? null,
            'duration_seconds' => $data['duration_seconds'] ?? 0,
            'is_free' => $data['is_free'] ?? false,
            'publish_at' => $data['publish_at'] ?? null,
            'status' => $data['status'] ?? 'draft',
            'position' => $course->lessons()->count(),
        ]);

        $this->audit->log('lesson.created', $lesson, [], $lesson->toArray(), $request);

        return response()->json(['lesson' => $lesson], 201);
    }

    public function updateLesson(Request $request, Lesson $lesson)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'content' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'in:draft,scheduled,published'],
            'is_free' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'min:0'],
            'publish_at' => ['sometimes', 'nullable', 'date'],
        ]);

        $lesson->update($data);

        return response()->json(['lesson' => $lesson->fresh()]);
    }

    public function addResource(Request $request, Lesson $lesson)
    {
        $data = $request->validate([
            'type' => ['required', 'in:file,link,text'],
            'title' => ['nullable', 'string', 'max:160'],
            'url' => ['nullable', 'url'],
            'path' => ['nullable', 'string', 'max:255'],
            'size' => ['nullable', 'integer', 'min:0'],
        ]);

        $resource = LessonResource::create([
            'lesson_id' => $lesson->id,
            'type' => $data['type'],
            'title' => $data['title'] ?? null,
            'url' => $data['url'] ?? null,
            'path' => $data['path'] ?? null,
            'size' => $data['size'] ?? 0,
        ]);

        return response()->json(['resource' => $resource], 201);
    }

    public function subjects()
    {
        return response()->json(['subjects' => Subject::orderBy('name')->get()]);
    }

    public function storeSubject(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'code' => ['nullable', 'string', 'max:30']]);

        return response()->json(['subject' => Subject::create($data)], 201);
    }
}
