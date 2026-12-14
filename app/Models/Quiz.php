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
        'description',
        'quiz_type',
        'results_json',
        'access_level',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'quiz_type' => QuizType::class,
            'results_json' => 'array',
            'access_level' => AccessLevel::class,
            'is_published' => 'boolean',
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('order_index');
    }
}
