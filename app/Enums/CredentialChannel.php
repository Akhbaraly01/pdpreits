<?php

namespace App\Enums;

/**
 * How an agent receives their console credentials.
 */
enum CredentialChannel: string
{
    case Email = 'email';
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Sms => 'SMS',
            self::Whatsapp => 'WhatsApp',
            self::Manual => 'Hand delivered',
        };
    }
}
