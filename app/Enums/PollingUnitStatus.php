<?php

namespace App\Enums;

enum PollingUnitStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Unavailable => 'Unavailable',
        };
    }
}
