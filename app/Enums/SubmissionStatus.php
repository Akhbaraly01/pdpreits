<?php

namespace App\Enums;

enum SubmissionStatus: string
{
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Verified = 'verified';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::UnderReview => 'Under review',
            self::Verified => 'Verified',
            self::Rejected => 'Rejected',
        };
    }
}
