<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LessonProgress extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected $table = 'lesson_progress';

    protected function casts(): array
    {
        return [

            'completed_at' => 'datetime',

        ];

    }
}
