<?php

namespace App\Enums;

enum VolunteerStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Waitlisted = 'waitlisted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Approved => 'Approved',
            self::Waitlisted => 'Waitlisted',
            self::Rejected => 'Rejected',
        };
    }
}
