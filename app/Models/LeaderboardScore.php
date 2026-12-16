<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaderboardScore extends Model
{
    protected $fillable = [
        'period_key',
        'subscriber_hash',
        'subscriber_label',
        'display_name',
        'total_points',
        'ai_prompts_count',
        'tokens_activated_count',
        'quizzes_completed_count',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'total_points' => 'integer',
            'ai_prompts_count' => 'integer',
            'tokens_activated_count' => 'integer',
            'quizzes_completed_count' => 'integer',
            'last_activity_at' => 'datetime',
        ];
    }
}
