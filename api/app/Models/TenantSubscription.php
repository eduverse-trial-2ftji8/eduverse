<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TenantSubscription extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'price' => 'decimal:2',

            'starts_at' => 'datetime',

            'ends_at' => 'datetime',

            'trial_ends_at' => 'datetime',

            'canceled_at' => 'datetime',

            'meta' => 'array',

        ];

    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');

    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);

    }
}
