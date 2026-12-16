<?php

namespace App\Models;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Token extends Model
{
    protected $fillable = [
        'code',
        'max_uses',
        'used_count',
        'status',
        'source_trigger',
        'reference_id',
        'subscriber_hash',
        'subscriber_label',
        'vas_trigger_code',
        'event_type',
        'metadata',
        'last_used_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'status' => TokenStatus::class,
            'source_trigger' => SourceTrigger::class,
            'metadata' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TokenLog::class);
    }

    public function remainingUses(): int
    {
        return max(0, $this->max_uses - $this->used_count);
    }
}
