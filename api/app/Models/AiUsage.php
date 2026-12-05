<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AiUsage extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    public $timestamps = false;

    protected $table = 'ai_usage';

    protected function casts(): array
    {
        return [

            'cost' => 'decimal:6',

        ];

    }
}
