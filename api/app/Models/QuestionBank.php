<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionBank extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];


    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
}
