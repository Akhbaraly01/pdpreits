<?php

namespace App\Enums;

enum DiscrepancyStatus: string
{
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Confirmed = 'confirmed';
    case Dismissed = 'dismissed';
    case PartiallyConfirmed = 'partially_confirmed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::UnderReview => 'Under Review',
            self::Confirmed => 'Confirmed',
            self::Dismissed => 'Dismissed',
            self::PartiallyConfirmed => 'Partially Confirmed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::UnderReview => 'primary',
            self::Confirmed => 'success',
            self::Dismissed => 'danger',
            self::PartiallyConfirmed => 'warning',
        };
    }
}
