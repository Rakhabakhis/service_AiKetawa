<?php

namespace App\Models;

use App\Enums\SourceTrigger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VasTrigger extends Model
{
    protected $fillable = [
        'trigger_code',
        'name',
        'event_type',
        'action_type',
        'source_trigger',
        'default_max_uses',
        'default_expires_in_days',
        'renewal_policy',
        'revoke_previous_on_issue',
        'category_id',
        'content_prompt',
        'max_content_chars',
        'fast_fallback_from_bank',
        'include_magic_url',
        'is_active',
        'hit_count',
        'last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'source_trigger' => SourceTrigger::class,
            'default_max_uses' => 'integer',
            'default_expires_in_days' => 'integer',
            'revoke_previous_on_issue' => 'boolean',
            'max_content_chars' => 'integer',
            'fast_fallback_from_bank' => 'boolean',
            'include_magic_url' => 'boolean',
            'is_active' => 'boolean',
            'hit_count' => 'integer',
            'last_triggered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $trigger): void {
            $trigger->trigger_code = strtoupper(trim((string) $trigger->trigger_code));
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
