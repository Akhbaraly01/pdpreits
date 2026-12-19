<?php

namespace App\Enums;

/**
 * Granular permission catalog for the election administration system.
 * Each permission follows the module.resource.action convention used by
 * the RBAC console (e.g. `users.users.manage`, `state_summary.upload_ec8d`).
 */
enum Permission: string
{
    // Users & roles
    case UsersView = 'users.users.view';
    case UsersManage = 'users.users.manage';
    case UsersPermissionsManage = 'users.permissions.manage';
    case RolesPermissionsManage = 'roles.permissions.manage';

    // Parties
    case PartiesView = 'parties.parties.view';
    case PartiesManage = 'parties.parties.manage';

    // Elections
    case ElectionsView = 'elections.elections.view';
    case ElectionsManage = 'elections.elections.manage';

    // Candidates
    case CandidatesView = 'candidates.candidates.view';
    case CandidatesManage = 'candidates.candidates.manage';

    // Submissions
    case SubmissionsView = 'submissions.submissions.view';
    case SubmissionsCreate = 'submissions.submissions.create';
    case SubmissionsVerify = 'submissions.submissions.verify';
    case SubmissionsManage = 'submissions.submissions.manage';

    // Evidence
    case EvidenceView = 'evidence.evidence.view';
    case EvidenceUpload = 'evidence.evidence.upload';
    case EvidenceManage = 'evidence.evidence.manage';

    // Discrepancies
    case DiscrepanciesView = 'discrepancies.discrepancies.view';
    case DiscrepanciesManage = 'discrepancies.discrepancies.manage';

    // Agent assignments
    case AgentAssignmentsView = 'agent_assignments.agent_assignments.view';
    case AgentAssignmentsManage = 'agent_assignments.agent_assignments.manage';

    // Audit logs
    case AuditLogsView = 'audit_logs.audit_logs.view';

    // Situation room
    case SituationRoomAccess = 'situation_room.situation_room.access';

    // Results & analytics
    case ResultsView = 'results.results.view';
    case ResultsExport = 'results.results.export';
    case AnalyticsView = 'analytics.analytics.view';

    // Settings
    case SettingsManage = 'settings.settings.manage';

    // Collation forms (EC8A–EC8D)
    case StateSummaryView = 'state_summary.state_summary.view';
    case StateSummaryUploadEc8d = 'state_summary.state_summary.upload_ec8d';
    case LgaSummaryView = 'lga_summary.lga_summary.view';
    case LgaSummaryUploadEc8c = 'lga_summary.lga_summary.upload_ec8c';
    case WardSummaryView = 'ward_summary.ward_summary.view';
    case WardSummaryUploadEc8b = 'ward_summary.ward_summary.upload_ec8b';
    case PollingUnitResultsUploadEc8a = 'polling_unit_results.polling_unit_results.upload_ec8a';
    case NationalSummaryUploadEc8e = 'national_summary.national_summary.upload_ec8e';

    // Geography
    case GeographyView = 'geography.geography.view';
    case GeographyManage = 'geography.geography.manage';

    // Civic engagement (public forms + admin inbox)
    case VolunteersView = 'volunteers.volunteers.view';
    case VolunteersManage = 'volunteers.volunteers.manage';
    case ContactView = 'contact.contact.view';
    case ContactManage = 'contact.contact.manage';

    // Public content (FAQ + media citations shown on the site)
    case ContentView = 'content.content.view';
    case ContentManage = 'content.content.manage';

    // Scoped team management: manage only subordinates inside your own
    // State/LGA/Ward/Polling Unit placement. May be granted temporarily.
    case TeamView = 'users.team.view';
    case TeamManage = 'users.team.manage';

    /**
     * Human-readable label for the permission picker.
     */
    public function label(): string
    {
        return match ($this) {
            self::UsersView => 'View users',
            self::UsersManage => 'Manage users',
            self::UsersPermissionsManage => 'Manage user permissions',
            self::RolesPermissionsManage => 'Manage roles & permissions',
            self::PartiesView => 'View parties',
            self::PartiesManage => 'Manage parties',
            self::ElectionsView => 'View elections',
            self::ElectionsManage => 'Manage elections',
            self::CandidatesView => 'View candidates',
            self::CandidatesManage => 'Manage candidates',
            self::SubmissionsView => 'View submissions',
            self::SubmissionsCreate => 'Create submissions',
            self::SubmissionsVerify => 'Verify submissions',
            self::SubmissionsManage => 'Manage submissions',
            self::EvidenceView => 'View evidence',
            self::EvidenceUpload => 'Upload evidence',
            self::EvidenceManage => 'Manage evidence',
            self::DiscrepanciesView => 'View discrepancy reports',
            self::DiscrepanciesManage => 'Manage discrepancy reports',
            self::AgentAssignmentsView => 'View agent assignments',
            self::AgentAssignmentsManage => 'Manage agent assignments',
            self::AuditLogsView => 'View audit logs',
            self::SituationRoomAccess => 'Access situation room',
            self::ResultsView => 'View results',
            self::ResultsExport => 'Export results',
            self::AnalyticsView => 'View analytics',
            self::SettingsManage => 'Manage settings',
            self::StateSummaryView => 'View state summary',
            self::StateSummaryUploadEc8d => 'Upload EC8D form',
            self::LgaSummaryView => 'View LGA summary',
            self::LgaSummaryUploadEc8c => 'Upload EC8C form',
            self::WardSummaryView => 'View ward summary',
            self::WardSummaryUploadEc8b => 'Upload EC8B form',
            self::PollingUnitResultsUploadEc8a => 'Upload EC8A form',
            self::NationalSummaryUploadEc8e => 'Upload EC8E form',
            self::GeographyView => 'View geography',
            self::GeographyManage => 'Manage geography',
            self::VolunteersView => 'View volunteer applications',
            self::VolunteersManage => 'Manage volunteer applications',
            self::ContactView => 'View contact messages',
            self::ContactManage => 'Manage contact messages',
            self::ContentView => 'View public content',
            self::ContentManage => 'Manage public content (FAQ & media)',
            self::TeamView => 'View team under you',
            self::TeamManage => 'Manage team under you',
        };
    }

    /**
     * All permission values as strings.
     */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }

    /**
     * Group permissions by module prefix for the RBAC catalog.
     */
    public static function catalog(): array
    {
        $groups = [];
        foreach (self::cases() as $permission) {
            [$module] = explode('.', $permission->value, 2);
            $groups[$module][] = $permission->value;
        }

        return $groups;
    }

    /**
     * Two-segment alias resolution (spec S64): `users.view` expands to
     * every `users.*.view` catalog entry and grants when any is held.
     */
    public static function alias(string $alias): array
    {
        [$module, $action] = explode('.', $alias, 2);

        return array_values(array_filter(self::values(), fn (string $p) => str_starts_with($p, $module.'.') && str_ends_with($p, '.'.$action)));
    }
}
