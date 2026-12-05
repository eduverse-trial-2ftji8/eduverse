<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Exam extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'starts_at' => 'datetime',

            'ends_at' => 'datetime',

            'settings' => 'array',

            'shuffle_questions' => 'boolean',

            'shuffle_options' => 'boolean',

            'negative_marking' => 'boolean',

            'pass_mark' => 'decimal:2',

        ];

    }

    public function examQuestions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class);

    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'exam_questions')->withPivot(['position', 'points'])->withTimestamps();

    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);

    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);

    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);

    }
}
