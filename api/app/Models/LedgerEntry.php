<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return [

            'debit' => 'decimal:2',

            'credit' => 'decimal:2',

        ];

    }
}
