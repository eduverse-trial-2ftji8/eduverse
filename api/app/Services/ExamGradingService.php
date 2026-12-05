<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\Question;
use Illuminate\Support\Carbon;

class ExamGradingService
{
    /**
     * Grade objective answers automatically; essay/short answers stay pending
     * human review (they are returned in the "needs_review" list).
     */
    public function grade(ExamAttempt $attempt, array $answers): array
    {
        $exam = $attempt->exam()->with('questions')->firstOrFail();
        $totalPossible = 0.0;
        $earned = 0.0;
        $needsReview = [];

        foreach ($exam->questions as $question) {
            $points = (float) ($question->pivot->points ?? $question->points);
            $totalPossible += $points;

            $submitted = $answers[$question->id] ?? null;
            $answer = ExamAnswer::firstOrNew([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
            ]);
            $answer->tenant_id = $attempt->tenant_id;
            $answer->answer = ['value' => $submitted];

            $graded = $this->gradeOne($question, $submitted, $points);

            if ($graded === null) {
                $answer->is_correct = null;
                $answer->points_awarded = 0;
                $needsReview[] = $question->id;
            } else {
                $answer->is_correct = $graded > 0;
                $answer->points_awarded = $graded;
                $answer->graded_at = \Illuminate\Support\Carbon::now();
                $earned += $graded;
            }

            $answer->save();
        }

        $attempt->max_score = $totalPossible;
        $attempt->score = $earned;
        $attempt->submitted_at = Carbon::now();
        $attempt->status = empty($needsReview) ? 'graded' : 'submitted';
        $attempt->passed = empty($needsReview)
            ? $earned >= ((float) $exam->pass_mark)
            : null;
        $attempt->save();

        return [
            'score' => $earned,
            'max_score' => $totalPossible,
            'needs_review' => $needsReview,
            'passed' => $attempt->passed,
        ];
    }

    /**
     * Returns awarded points, or null when a human must grade the answer.
     */
    protected function gradeOne(Question $question, mixed $submitted, float $points): ?float
    {
        if ($submitted === null || $submitted === '') {
            return 0.0;
        }

        $value = is_array($submitted) && array_key_exists('value', $submitted) ? $submitted['value'] : $submitted;
        $correct = $question->correct ?? [];

        return match ($question->type) {
            'mcq', 'true_false' => $this->equalsLoose($value, $correct['value'] ?? null) ? $points : 0.0,
            'multiple_select' => $this->sameSet((array) $value, (array) ($correct['values'] ?? [])) ? $points : 0.0,
            'fill_blank' => $this->matchesAny(normalizeAnswer($value), $correct['accepted'] ?? []) ? $points : 0.0,
            'matching', 'ordering' => $this->sameSet((array) $value, (array) ($correct['values'] ?? [])) ? $points : 0.0,
            default => null,
        };
    }

    protected function equalsLoose(mixed $a, mixed $b): bool
    {
        return normalizeAnswer($a) === normalizeAnswer($b);
    }

    protected function sameSet(array $a, array $b): bool
    {
        $a = array_map('normalizeAnswer', $a);
        $b = array_map('normalizeAnswer', $b);
        sort($a);
        sort($b);

        return $a === $b;
    }

    protected function matchesAny(string $value, array $accepted): bool
    {
        foreach ($accepted as $candidate) {
            if (normalizeAnswer($candidate) === $value) {
                return true;
            }
        }

        return false;
    }
}
