<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GuardianRelationship extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'access_rules' => 'array',

            'verified_at' => 'datetime',

        ];

    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_user_id');

    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');

    }
}
