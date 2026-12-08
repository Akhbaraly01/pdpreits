<?php

namespace App\Enums;

enum DonationStatus: string
{
    case Pledged = 'pledged';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pledged => 'Pledge recorded',
            self::Paid => 'Paid',
            self::Failed => 'Failed',
            self::Refunded => 'Refunded',
        };
    }
}
