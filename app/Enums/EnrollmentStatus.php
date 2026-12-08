<?php

namespace App\Enums;

/**
 * Enrollment lifecycle for an account created through the console.
 */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Invited = 'invited';
    case Pending = 'pending';
    case Suspended = 'suspended';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Invited => 'Invited',
            self::Pending => 'Pending review',
            self::Suspended => 'Suspended',
            self::Archived => 'Archived',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Invited => 'primary',
            self::Pending => 'warning',
            self::Suspended => 'danger',
            self::Archived => 'neutral',
        };
    }
}
