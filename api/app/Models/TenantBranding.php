<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantBranding extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected $table = 'tenant_branding';

    protected function casts(): array
    {
        return [

            'socials' => 'array',

            'seo' => 'array',

            'navigation' => 'array',

        ];

    }
}
