<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lesson extends Model
{
    use HasFactory, BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [

            'is_free' => 'boolean',

            'publish_at' => 'datetime',

        ];

    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);

    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');

    }

    public function resources(): HasMany
    {
        return $this->hasMany(LessonResource::class);

    }

    public function videoAsset(): BelongsTo
    {
        return $this->belongsTo(VideoAsset::class, 'video_asset_id');

    }
}
