<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Certificate extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'issued_at' => 'datetime',

            'meta' => 'array',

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
