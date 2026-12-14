<?php

namespace App\Enums;

enum SourceTrigger: string
{
    case Manual = 'manual';
    case PaymentGateway = 'payment_gateway';
    case Dcb = 'dcb';
    case Promo = 'promo';
    case Registration = 'registration';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Generate Manual Admin',
            self::PaymentGateway => 'Payment Gateway',
            self::Dcb => 'Direct Carrier Billing (Pulsa)',
            self::Promo => 'Klaim Promo',
            self::Registration => 'Registrasi Pengguna',
        };
    }
}
