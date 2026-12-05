<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CourseEnrollment extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'enrolled_at' => 'datetime',

            'expires_at' => 'datetime',

        ];

    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);

    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');

    }
}
