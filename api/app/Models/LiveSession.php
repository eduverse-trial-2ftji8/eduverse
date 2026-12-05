<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LiveSession extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'starts_at' => 'datetime',

            'ends_at' => 'datetime',

            'settings' => 'array',

        ];

    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);

    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);

    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');

    }
}
