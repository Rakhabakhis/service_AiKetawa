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
        'source_type',
        'ai_provider',
        'content_hash',
        'generated_for_date',
        'is_daily_featured',
        'likes_count',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'access_level' => AccessLevel::class,
            'generated_for_date' => 'date',
            'is_daily_featured' => 'boolean',
            'likes_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StaticJoke $joke): void {
            if (blank($joke->source_type)) {
                $joke->source_type = 'manual';
            }

            if ($joke->isDirty('content') || blank($joke->content_hash)) {
                $joke->content_hash = self::computeContentHash((string) $joke->content);
            }
        });
    }

    public static function normalizeForComparison(string $content): string
    {
        $lower = mb_strtolower(trim($content));
        $noQuotes = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower) ?? $lower;

        return trim(preg_replace('/\s+/u', ' ', $noQuotes) ?? $noQuotes);
    }

    public static function computeContentHash(string $content): string
    {
        return hash('sha256', self::normalizeForComparison($content));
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

    public function scopeDraft(Builder $query): Builder
    {
        return $query->whereNull('published_at');
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')
            ->where('published_at', '>', now());
    }

    public function scopeDailyFeatured(Builder $query): Builder
    {
        return $query->where('is_daily_featured', true);
    }
}
