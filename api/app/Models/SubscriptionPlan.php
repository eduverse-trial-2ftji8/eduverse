<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'limits' => 'array',

            'features' => 'array',

            'price_monthly' => 'decimal:2',

            'price_yearly' => 'decimal:2',

            'is_active' => 'boolean',

        ];

    }
}
