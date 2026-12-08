<?php

namespace App\Enums;

enum ElectionStatus: string
{
    case Upcoming = 'upcoming';
    case Live = 'live';
    case Collation = 'collation';
    case Declared = 'declared';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Upcoming => 'Upcoming',
            self::Live => 'Voting live',
            self::Collation => 'Collation',
            self::Declared => 'Declared',
            self::Archived => 'Archived',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Live, self::Collation], true);
    }
}
