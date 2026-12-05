<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Assignment extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'due_at' => 'datetime',

            'max_points' => 'decimal:2',

            'allow_late' => 'boolean',

            'rubric' => 'array',

            'attachments' => 'array',

        ];

    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);

    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

}
