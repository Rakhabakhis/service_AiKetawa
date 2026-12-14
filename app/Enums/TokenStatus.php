<?php

namespace App\Enums;

enum TokenStatus: string
{
    case Active = 'active';
    case Exhausted = 'exhausted';
    case Expired = 'expired';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Exhausted => 'Habis',
            self::Expired => 'Kedaluwarsa',
            self::Revoked => 'Dicabut',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Exhausted => 'gray',
            self::Expired => 'warning',
            self::Revoked => 'danger',
        };
    }
}
