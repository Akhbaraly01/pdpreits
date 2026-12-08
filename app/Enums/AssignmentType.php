<?php

namespace App\Enums;

enum AssignmentType: string
{
    case PollingUnit = 'polling_unit';
    case Ward = 'ward';
    case Lga = 'lga';
    case State = 'state';

    public function label(): string
    {
        return match ($this) {
            self::PollingUnit => 'Polling Unit Agent',
            self::Ward => 'Ward Agent',
            self::Lga => 'LGA Agent',
            self::State => 'State Agent',
        };
    }
}
