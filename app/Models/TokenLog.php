<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TokenLog extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'token_id',
        'prompt_topic',
        'category',
        'ip_address',
        'ai_provider',
        'is_fallback',
        'ai_status',
        'error_code',
        'response_time_ms',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_fallback' => 'boolean',
            'response_time_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(Token::class);
    }

    public function prunable(): Builder
    {
        $days = config('aiketawa.retention.log_prune_days', 90);

        return static::query()->where('created_at', '<=', now()->subDays($days));
    }
}
