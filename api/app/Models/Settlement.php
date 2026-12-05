<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Settlement extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'amount' => 'decimal:2',

            'period_start' => 'date',

            'period_end' => 'date',

            'paid_at' => 'datetime',

        ];

    }
}
