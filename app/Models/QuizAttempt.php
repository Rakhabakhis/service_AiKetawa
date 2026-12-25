<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAttempt extends Model
{
    protected $fillable = [
        'quiz_id',
        'subscriber_hash',
        'correct_count',
        'total_questions',
        'points_awarded',
        'answers_json',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'correct_count' => 'integer',
            'total_questions' => 'integer',
            'points_awarded' => 'integer',
            'answers_json' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
