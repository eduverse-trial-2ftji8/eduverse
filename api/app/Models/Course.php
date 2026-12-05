<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Course extends Model
{
    use HasFactory, BelongsToTenant, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'price' => 'decimal:2',

            'published_at' => 'datetime',

            'is_public' => 'boolean',

        ];

    }

    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('position');

    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position');

    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);

    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);

    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'level_id');

    }
}
