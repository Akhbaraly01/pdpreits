<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Completed = 'completed';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Completed => 'Completed',
            self::Suspended => 'Suspended',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'neutral',
            self::Completed => 'primary',
            self::Suspended => 'danger',
        };
    }
}
