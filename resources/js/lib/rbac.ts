/**
 * Pure presentation helpers for the admin RBAC console.
 */

export interface RbacMatrixRow {
    role: string;
    label?: string;
    permissions: string[];
    user_count?: number;
    is_core?: boolean;
    is_custom?: boolean;
    is_retired?: boolean;
}

export interface RbacStatsShape {
    totalRoles: number;
    totalPermissions: number;
    coreRoles: number;
    assignments: number;
}

export interface CatalogGroup {
    module: string;
    permissions: string[];
}

export interface RoleSelectionDiff {
    grant: string[];
    revoke: string[];
}

export const ROLE_SLUG_PATTERN = /^[a-z][a-z0-9_]{2,39}$/;

export function humanizeRole(slug: string): string {
    return slug.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

export function roleLabel(row: { role: string; label?: string }): string {
    return row.label && row.label.trim() !== '' ? row.label : humanizeRole(row.role);
}

export function slugifyRole(name: string): string {
    const slug = name
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 40)
        .replace(/_+$/g, '');

    return slug.replace(/^[0-9_]+/, '');
}

export function roleBadge(row: { is_core?: boolean; is_custom?: boolean }): {
    label: string;
    className: string;
} {
    if (row.is_custom) {
        return { label: 'Custom', className: 'bg-primary/10 text-primary' };
    }

    if (row.is_core) {
        return { label: 'Core', className: 'bg-warning/10 text-warning' };
    }

    return { label: 'Built-in', className: 'bg-foreground/5 text-muted' };
}

export function matrixStats(rows: RbacMatrixRow[], catalogSize: number): RbacStatsShape {
    return {
        totalRoles: rows.length,
        totalPermissions: catalogSize,
        coreRoles: rows.filter((row) => row.is_core === true).length,
        assignments: rows.reduce((total, row) => total + (row.user_count ?? 0), 0),
    };
}

export function groupCatalog(catalog: string[]): CatalogGroup[] {
    const groups = new Map<string, string[]>();

    for (const permission of catalog) {
        const module = permission.split('.')[0] ?? permission;
        const bucket = groups.get(module);

        if (bucket) {
            bucket.push(permission);
        } else {
            groups.set(module, [permission]);
        }
    }

    return Array.from(groups, ([module, permissions]) => ({ module, permissions }));
}

export function filterCatalog(catalog: string[], query: string): string[] {
    const q = query.trim().toLowerCase();

    if (q === '') {
        return catalog;
    }

    return catalog.filter((permission) => permission.toLowerCase().includes(q));
}

export function diffRoleSelection(selected: Iterable<string>, granted: string[]): RoleSelectionDiff {
    const selectedSet = new Set(selected);
    const grantedSet = new Set(granted);

    return {
        grant: Array.from(selectedSet).filter((permission) => !grantedSet.has(permission)),
        revoke: granted.filter((permission) => !selectedSet.has(permission)),
    };
}
