<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizQuestion extends Model
{
    protected $touches = ['quiz'];

    protected $fillable = [
        'quiz_id',
        'question_text',
        'options_json',
        'order_index',
    ];

    protected function casts(): array
    {
        return [
            'options_json' => 'array',
            'order_index' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
