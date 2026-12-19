<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case PartyAdmin = 'party_admin';
    case AnalystAdmin = 'analyst_admin';
    case StateAdmin = 'state_admin';
    case LgaAdmin = 'lga_admin';
    case SituationRoomAdmin = 'situation_room_admin';
    case SuperAgent = 'super_agent';
    case Agent = 'agent';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Administrator',
            self::PartyAdmin => 'Party Admin',
            self::AnalystAdmin => 'Analyst Admin',
            self::StateAdmin => 'State Admin',
            self::LgaAdmin => 'LGA Admin',
            self::SituationRoomAdmin => 'Situation Room Admin',
            self::SuperAgent => 'Super Agent',
            self::Agent => 'Field Agent',
            self::Viewer => 'Viewer',
        };
    }

    public function isSuperAdmin(): bool
    {
        return $this === self::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin], true);
    }

    public function canAccessAdmin(): bool
    {
        return $this !== self::Viewer;
    }

    public function canAccessSituationRoom(): bool
    {
        return in_array($this, [
            self::SuperAdmin,
            self::Admin,
            self::SituationRoomAdmin,
            self::AnalystAdmin,
            self::StateAdmin,
        ], true);
    }

    public function canVerify(): bool
    {
        return in_array($this, [
            self::SuperAdmin,
            self::Admin,
            self::SituationRoomAdmin,
            self::AnalystAdmin,
            self::StateAdmin,
        ], true);
    }

    public function canManageUsers(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin], true);
    }

    public function canManagePartyResults(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::PartyAdmin], true);
    }

    /**
     * Console landing path for the role. Super admin lands on the admin
     * dashboard; every other console role lands on its domain page.
     */
    public function landingPath(): string
    {
        return match ($this) {
            self::SuperAdmin, self::Admin, self::AnalystAdmin, self::SituationRoomAdmin,
            self::PartyAdmin, self::Viewer => '/admin/dashboard',
            self::StateAdmin => '/admin/states',
            self::LgaAdmin => '/admin/lgas',
            self::SuperAgent, self::Agent => '/submission/create',
        };
    }

    /**
     * Default permissions granted to this role. Super admin gets everything.
     */
    public function defaultPermissions(): array
    {
        if ($this === self::SuperAdmin) {
            return ['*'];
        }

        return match ($this) {
            self::Admin => [
                'users.view', 'users.manage',
                'roles.permissions.manage',
                'parties.view', 'parties.manage',
                'elections.view', 'elections.manage',
                'submissions.view', 'submissions.create', 'submissions.verify', 'submissions.manage',
                'evidence.view', 'evidence.upload', 'evidence.manage',
                'discrepancies.view', 'discrepancies.manage',
                'agent_assignments.view', 'agent_assignments.manage',
                'audit_logs.view', 'situation_room.access',
                'results.view', 'results.export',
                'settings.manage',
                'state_summary.view', 'state_summary.upload_ec8d',
                'lga_summary.view', 'lga_summary.upload_ec8c',
                'ward_summary.view', 'ward_summary.upload_ec8b',
                'polling_unit_results.upload_ec8a',
                'analytics.view',
                'candidates.view', 'candidates.manage',
                'geography.view', 'geography.manage',
                'national_summary.upload_ec8e',
                'volunteers.view', 'volunteers.manage',
                'contact.view', 'contact.manage',
                'content.view', 'content.manage',
            ],
            self::PartyAdmin => [
                'parties.view',
                'submissions.view',
                'evidence.view',
                'results.view',
                'analytics.view',
                'candidates.view',
            ],
            self::AnalystAdmin => [
                'submissions.view', 'submissions.verify',
                'evidence.view',
                'results.view', 'results.export',
                'analytics.view',
                'situation_room.access',
                'discrepancies.view',
                'candidates.view',
            ],
            self::StateAdmin => [
                'submissions.view', 'submissions.verify',
                'evidence.view',
                'results.view',
                'state_summary.view', 'state_summary.upload_ec8d',
                'lga_summary.view',
                'ward_summary.view',
                'situation_room.access',
                'discrepancies.view', 'discrepancies.manage',
                'candidates.view',
            ],
            self::LgaAdmin => [
                'submissions.view', 'submissions.verify',
                'evidence.view',
                'results.view',
                'lga_summary.view', 'lga_summary.upload_ec8c',
                'ward_summary.view',
                'situation_room.access',
                'discrepancies.view', 'discrepancies.manage',
                'candidates.view',
            ],
            self::SituationRoomAdmin => [
                'submissions.view', 'submissions.verify', 'submissions.manage',
                'evidence.view',
                'results.view',
                'situation_room.access',
                'discrepancies.view', 'discrepancies.manage',
                'candidates.view',
            ],
            self::SuperAgent => [
                'submissions.view', 'submissions.verify',
                'evidence.view',
                'results.view',
                'ward_summary.view', 'ward_summary.upload_ec8b',
                'polling_unit_results.upload_ec8a',
                'situation_room.access',
                'discrepancies.view', 'discrepancies.manage',
                'candidates.view',
            ],
            self::Agent => [
                'submissions.create',
                'evidence.upload',
                'polling_unit_results.upload_ec8a',
                'candidates.view',
            ],
            self::Viewer => [],
        };
    }

    /**
     * Console roles that may see the /admin shell (all except Viewer).
     */
    public static function consoleRoles(): array
    {
        return array_values(array_filter(self::cases(), fn ($r) => $r->canAccessAdmin()));
    }
}
