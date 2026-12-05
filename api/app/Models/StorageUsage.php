<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StorageUsage extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    public $timestamps = false;

    protected $table = 'storage_usage';

    protected function casts(): array
    {
        return [

            'recorded_at' => 'datetime',

        ];

    }
}
