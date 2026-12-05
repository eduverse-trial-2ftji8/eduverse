<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VideoPlaybackSession extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return [

            'expires_at' => 'datetime',

        ];

    }
}
