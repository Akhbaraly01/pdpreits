<?php

namespace App\Enums;

enum SourceReliability: string
{
    case Official = 'official';
    case Verified = 'verified';
    case Community = 'community';
    case Unverified = 'unverified';

    public function label(): string
    {
        return match ($this) {
            self::Official => 'Official source',
            self::Verified => 'Verified independently',
            self::Community => 'Community reported',
            self::Unverified => 'Unverified',
        };
    }
}
