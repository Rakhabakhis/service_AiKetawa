<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\QuizType;
use App\Observers\QuizObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(QuizObserver::class)]
class Quiz extends Model
{
    protected $fillable = [
        'slug',
        'title',
        'theme',
        'description',
        'quiz_type',
        'points_per_correct',
        'results_json',
        'access_level',
        'is_published',
        'is_auto_generated',
        'generated_for_date',
    ];

    protected function casts(): array
    {
        return [
            'quiz_type' => QuizType::class,
            'points_per_correct' => 'integer',
            'results_json' => 'array',
            'access_level' => AccessLevel::class,
            'is_published' => 'boolean',
            'is_auto_generated' => 'boolean',
            'generated_for_date' => 'date',
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('order_index');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
