<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiApiKey extends Model
{
    protected $fillable = [
        'provider',
        'label',
        'api_key',
        'masked_key',
        'model',
        'available_models',
        'base_url',
        'priority',
        'is_active',
        'usage_count',
        'last_used_at',
        'last_error_code',
        'cooldown_until',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'available_models' => 'array',
            'priority' => 'integer',
            'is_active' => 'boolean',
            'usage_count' => 'integer',
            'last_used_at' => 'datetime',
            'cooldown_until' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if ($record->isDirty('api_key') && filled($record->api_key)) {
                $record->masked_key = self::maskSecret((string) $record->api_key);
            }
        });
    }

    public static function maskSecret(string $secret): string
    {
        $trimmed = trim($secret);
        $length = strlen($trimmed);

        if ($length <= 8) {
            return str_repeat('•', max(4, $length));
        }

        return substr($trimmed, 0, 4) . '••••' . substr($trimmed, -4);
    }
}
