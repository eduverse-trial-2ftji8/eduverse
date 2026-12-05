<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\LearningPath;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LearningPathController extends Controller
{
    public function index()
    {
        return response()->json([
            'paths' => LearningPath::orderBy('id')->get()->map(function (LearningPath $path) {
                $courses = Course::whereIn('id', $path->course_ids ?? [])->get(['id', 'title', 'status']);

                return [
                    'id' => $path->id,
                    'title' => $path->title,
                    'courses' => $courses,
                    'course_ids' => $path->course_ids ?? [],
                    'created_at' => $path->created_at?->toIso8601String(),
                ];
            }),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'course_ids' => ['required', 'array', 'min:1'],
            'course_ids.*' => ['integer', Rule::exists('courses', 'id')],
        ]);

        $path = LearningPath::create([
            'title' => $data['title'],
            'course_ids' => array_values(array_unique($data['course_ids'])),
        ]);

        return response()->json(['path' => $path], 201);
    }

    public function update(Request $request, LearningPath $path)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'course_ids' => ['sometimes', 'array', 'min:1'],
            'course_ids.*' => ['integer', Rule::exists('courses', 'id')],
        ]);

        $path->update($data);

        return response()->json(['path' => $path->fresh()]);
    }

    public function destroy(LearningPath $path)
    {
        $path->delete();

        return response()->json(['deleted' => true]);
    }
}
