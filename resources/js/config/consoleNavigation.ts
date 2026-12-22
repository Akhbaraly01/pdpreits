import {
    LayoutDashboard,
    Users,
    KeyRound,
    BarChart3,
    Package,
    FolderTree,
    Store,
    ShoppingCart,
    DollarSign,
    Wallet,
    Stethoscope,
    BookOpen,
    Building2,
    HelpCircle,
    Hotel,
    UtensilsCrossed,
    Plane,
    Briefcase,
    Menu,
    Server,
    Settings,
    ShieldCheck,
    ListChecks,
    Handshake,
    ShoppingBag,
    Mail,
    BadgeCheck,
    Boxes,
    Pill,
    Scale,
    Star,
    CreditCard,
    Bell,
    Truck,
    Home,
    FileText,
    Images,
    LayoutGrid,
    FormInput,
    HeartHandshake,
    Flag,
    Tractor,
    Tag,
    MessageSquare,
    UserPlus,
    Network,
    Map,
    MapPin,
    Calendar,
    type LucideIcon,
} from 'lucide-react';
import type { ConsoleNavItem } from '@/types';

export { type ConsoleNavItem };

/**
 * Central administration navigation registry for the election system.
 *
 * One entry per real admin web route (routes/web.php admin groups).
 * Visibility is decided solely by the SERVER-shared workspace.adminHrefs,
 * which mirrors the route middleware (role:/permission:/
 * role-permission:) exactly — the sidebar shows precisely the pages the
 * user can open. The optional `permission` field documents the catalog
 * permission associated with the page; it does not filter visibility.
 * Hiding nav is UX, never authorization: every /admin/* route stays
 * guarded by backend middleware.
 */
export const adminNavigation: ConsoleNavItem[] = [
    // Command
    { label: 'Dashboard', href: '/admin/dashboard', icon: ShieldCheck, group: 'Command' },
    { label: 'Hierarchy', href: '/admin/hierarchy', icon: Network, group: 'Command' },
    { label: 'Messages', href: '/admin/messages', icon: MessageSquare, group: 'Command' },
    { label: 'Analytics', href: '/admin/analytics', icon: BarChart3, group: 'Command', permission: 'analytics.analytics.view' },

    // People
    { label: 'Enrollment', href: '/admin/enrollment', icon: UserPlus, group: 'People', permission: 'users.users.manage' },
    { label: 'Users', href: '/admin/users', icon: Users, group: 'People', permission: 'users.users.manage' },
    { label: 'Roles & Permissions', href: '/admin/rbac', icon: KeyRound, group: 'People', permission: 'roles.permissions.manage' },

    // Elections
    { label: 'Parties', href: '/admin/parties', icon: Flag, group: 'Elections', permission: 'parties.parties.view' },
    { label: 'Elections', href: '/admin/elections', icon: Calendar, group: 'Elections', permission: 'elections.elections.view' },
    { label: 'Candidates', href: '/admin/candidates', icon: UserPlus, group: 'Elections', permission: 'candidates.candidates.view' },

    // Operations
    { label: 'Submissions', href: '/admin/submissions', icon: FileText, group: 'Operations', permission: 'submissions.submissions.view' },
    { label: 'Agent Assignments', href: '/admin/agent-assignments', icon: Users, group: 'Operations', permission: 'agent_assignments.agent_assignments.view' },
    { label: 'Situation Room', href: '/situation-room', icon: ShieldCheck, group: 'Operations', permission: 'situation_room.situation_room.access' },

    // Geography
    { label: 'States', href: '/admin/states', icon: Map, group: 'Geography', permission: 'state_summary.state_summary.view' },
    { label: 'LGAs', href: '/admin/lgas', icon: Building2, group: 'Geography', permission: 'lga_summary.lga_summary.view' },
    { label: 'Wards', href: '/admin/wards', icon: MapPin, group: 'Geography', permission: 'lga_summary.lga_summary.view' },
    { label: 'Polling Units', href: '/admin/polling-units', icon: Map, group: 'Geography', permission: 'geography.geography.view' },
    { label: 'Geography', href: '/admin/geography', icon: LayoutGrid, group: 'Geography', permission: 'geography.geography.view' },

    // Collation forms (EC8A–EC8D)
    { label: 'EC8A - Polling Unit Results', href: '/admin/ec8a', icon: Package, group: 'Collation', permission: 'polling_unit_results.polling_unit_results.upload_ec8a' },
    { label: 'EC8B - Ward Summary', href: '/admin/ec8b', icon: Map, group: 'Collation', permission: 'ward_summary.ward_summary.upload_ec8b' },
    { label: 'EC8C - LGA Summary', href: '/admin/ec8c', icon: Building2, group: 'Collation', permission: 'lga_summary.lga_summary.upload_ec8c' },
    { label: 'EC8D - State Summary', href: '/admin/ec8d', icon: Map, group: 'Collation', permission: 'state_summary.state_summary.upload_ec8d' },
    { label: 'EC8E - National Collation', href: '/admin/ec8e', icon: Flag, group: 'Collation', permission: 'national_summary.national_summary.upload_ec8e' },

    // Security
    { label: 'Audit Logs', href: '/admin/audit-logs', icon: ShieldCheck, group: 'Security', permission: 'audit_logs.audit_logs.view' },
    { label: 'Settings', href: '/admin/settings', icon: Settings, group: 'Security', permission: 'settings.settings.manage' },

    // Civic engagement & public content
    { label: 'Volunteers', href: '/admin/volunteers', icon: HeartHandshake, group: 'Civic', permission: 'volunteers.volunteers.view' },
    { label: 'Contact Messages', href: '/admin/contacts', icon: Mail, group: 'Civic', permission: 'contact.contact.view' },
    { label: 'Public Content', href: '/admin/content', icon: FileText, group: 'Civic', permission: 'content.content.view' },
];

/**
 * True when currentPath is the nav href itself or a detail page beneath it.
 */
export function matchesNavPath(href: string, currentPath: string): boolean {
    if (href === currentPath) return true;

    const base = href.endsWith('/') ? href.slice(0, -1) : href;

    return currentPath.startsWith(`${base}/`);
}

/**
 * UX-only check for the console's "Access denied" fallback.
 */
export function canViewAdminPath(currentPath: string, hrefs: string[] | null): boolean {
    if (currentPath === '/profile') return true;
    if (hrefs === null) return true;

    return hrefs.some((href) => matchesNavPath(href, currentPath));
}
