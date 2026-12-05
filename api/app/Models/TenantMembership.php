<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TenantMembership extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'metadata' => 'array',

            'joined_at' => 'datetime',

            'expires_at' => 'datetime',

        ];

    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);

    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);

    }
}
