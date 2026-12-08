<?php

namespace App\Enums;

enum DiscrepancyResolution: string
{
    case Confirmed = 'confirmed';
    case Dismissed = 'dismissed';
    case PartiallyConfirmed = 'partially_confirmed';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmed',
            self::Dismissed => 'Dismissed',
            self::PartiallyConfirmed => 'Partially Confirmed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Confirmed => 'success',
            self::Dismissed => 'neutral',
            self::PartiallyConfirmed => 'warning',
        };
    }
}
