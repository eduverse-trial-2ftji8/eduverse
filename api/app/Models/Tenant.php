<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'settings' => 'array',

        ];

    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');

    }

    public function branding(): HasOne
    {
        return $this->hasOne(TenantBranding::class);

    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);

    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);

    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);

    }

    public function subscription(): HasOne
    {
        return $this->hasOne(TenantSubscription::class)->latestOfMany();

    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function limit(string $key, int $default = 0): int
    {
        $limits = $this->subscription?->plan?->limits ?? [];

        return (int) ($limits[$key] ?? $default);
    }


    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }
}
