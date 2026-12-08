import {
    LayoutDashboard,
    Users,
    KeyRound,
    Building2,
    Calendar,
    FileText,
    ShieldCheck,
    Map,
    Flag,
    BarChart3,
    Settings,
    UserPlus,
    Network,
    type LucideIcon,
} from 'lucide-react';
import type { ConsoleNavItem } from '@/types';

export { type ConsoleNavItem };

/**
 * Central administration navigation registry for PRPIEIS.
 *
 * Visibility is decided by auth.permissions shared from the server.
 * Hiding nav entries is UX only; every /admin/* route remains guarded
 * by backend middleware.
 */
export const adminNavigation: ConsoleNavItem[] = [
    // Command
    { label: 'Dashboard', href: '/admin/dashboard', icon: LayoutDashboard, group: 'Command' },
    { label: 'Hierarchy', href: '/admin/hierarchy', icon: Network, group: 'Command' },
    { label: 'Analytics', href: '/admin/analytics', icon: BarChart3, group: 'Command', permission: 'analytics.view' },

    // People
    { label: 'Enrollment', href: '/admin/enrollment', icon: UserPlus, group: 'People', permission: 'users.manage' },
    { label: 'Users', href: '/admin/users', icon: Users, group: 'People', permission: 'users.manage' },
    { label: 'Roles & Permissions', href: '/admin/rbac', icon: KeyRound, group: 'People', permission: 'roles.permissions.manage' },

    // Elections
    { label: 'Parties', href: '/admin/parties', icon: Flag, group: 'Elections', permission: 'parties.view' },
    { label: 'Elections', href: '/admin/elections', icon: Calendar, group: 'Elections', permission: 'elections.view' },

    // Operations
    { label: 'Submissions', href: '/admin/submissions', icon: FileText, group: 'Operations', permission: 'submissions.view' },
    { label: 'Agent Assignments', href: '/admin/agent-assignments', icon: Users, group: 'Operations', permission: 'agent_assignments.view' },
    { label: 'Situation Room', href: '/situation-room', icon: ShieldCheck, group: 'Operations', permission: 'situation_room.access' },

    // Geography
    { label: 'States', href: '/admin/states', icon: Map, group: 'Geography', permission: 'state_summary.view' },
    { label: 'LGAs', href: '/admin/lgas', icon: Building2, group: 'Geography', permission: 'lga_summary.view' },

    // Security
    { label: 'Audit Logs', href: '/admin/audit-logs', icon: ShieldCheck, group: 'Security', permission: 'audit_logs.view' },
    { label: 'Settings', href: '/admin/settings', icon: Settings, group: 'Security', permission: 'settings.manage' },
];

/**
 * True when currentPath is the nav href itself or a detail page beneath it.
 */
export function matchesNavPath(href: string, currentPath: string): boolean {
    if (href === currentPath) {
        return true;
    }

    const base = href.endsWith('/') ? href.slice(0, -1) : href;

    return currentPath.startsWith(`${base}/`);
}

/**
 * UX-only check for the console's "Access denied" fallback.
 */
export function canViewAdminPath(currentPath: string, hrefs: string[] | null): boolean {
    if (hrefs === null) {
        return true;
    }

    return hrefs.some((href) => matchesNavPath(href, currentPath));
}
