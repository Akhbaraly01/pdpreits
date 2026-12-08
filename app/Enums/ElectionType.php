<?php

namespace App\Enums;

enum ElectionType: string
{
    case Presidential = 'presidential';
    case Governorship = 'governorship';
    case Senatorial = 'senatorial';
    case HouseOfRepresentatives = 'house_of_representatives';
    case StateAssembly = 'state_assembly';
    case LocalGovernment = 'local_government';

    public function label(): string
    {
        return match ($this) {
            self::Presidential => 'Presidential',
            self::Governorship => 'Governorship',
            self::Senatorial => 'Senatorial',
            self::HouseOfRepresentatives => 'House of Representatives',
            self::StateAssembly => 'State House of Assembly',
            self::LocalGovernment => 'Local Government',
        };
    }
}
