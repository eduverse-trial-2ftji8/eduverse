<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeSource extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];


    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }
}
