<?php

namespace App\Enums;

enum AccessLevel: string
{
    case Public = 'public';
    case TokenActive = 'token_active';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Publik (Gratis)',
            self::TokenActive => 'Khusus Token Aktif',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Public => 'success',
            self::TokenActive => 'warning',
        };
    }
}
