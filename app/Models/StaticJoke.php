<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Observers\StaticJokeObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(StaticJokeObserver::class)]
class StaticJoke extends Model
{
    protected $fillable = [
        'category_id',
        'slug',
        'content',
        'access_level',
        'is_daily_featured',
        'likes_count',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'access_level' => AccessLevel::class,
            'is_daily_featured' => 'boolean',
            'likes_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeDailyFeatured(Builder $query): Builder
    {
        return $query->where('is_daily_featured', true);
    }
}
