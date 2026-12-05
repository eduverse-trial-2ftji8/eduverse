<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'subtotal' => 'decimal:2',

            'discount' => 'decimal:2',

            'tax' => 'decimal:2',

            'total' => 'decimal:2',

            'due_at' => 'datetime',

            'issued_at' => 'datetime',

            'paid_at' => 'datetime',

            'meta' => 'array',

        ];

    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);

    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');

    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);

    }
}
