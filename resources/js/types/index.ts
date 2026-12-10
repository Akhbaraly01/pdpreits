export type GeoRef = { id: number; name: string };

export type AuthScope = {
    level: 'state' | 'lga' | 'ward' | 'polling_unit' | null;
    label: string;
    is_national: boolean;
    state: GeoRef | null;
    lga: GeoRef | null;
    ward: GeoRef | null;
    polling_unit: GeoRef | null;
};

export type AuthUser = {
    id: number;
    name: string;
    full_name: string;
    initials: string;
    email: string;
    phone: string | null;
    role: string | null;
    role_label: string | null;
    status: string | null;
    enrollment_status: string | null;
    is_super_admin: boolean;
    can_access_situation_room: boolean;
    can_verify: boolean;
    can_manage_users: boolean;
    can_manage_party_results: boolean;
    permissions: string[];
    scope: AuthScope;
};

export type Brand = {
    name: string;
    short_name: string;
    acronym: string;
    party: string;
    party_acronym: string;
    tagline: string;
    logo: string;
};

export type Flash = {
    success: string | null;
    error: string | null;
};

export type NotificationItem = {
    id: string;
    title: string;
    description: string;
    time: string | null;
    href: string;
    type: 'info' | 'success' | 'warning' | 'error';
};

export type WorkspaceProps = {
    current: string;
    landing: string;
    adminHrefs: string[];
    is_national: boolean;
};

export type SharedProps = {
    appName: string;
    brand: Brand;
    demoMode: boolean;
    supportEmail: string;
    auth: {
        user: AuthUser | null;
    };
    flash: Flash;
    notifications?: NotificationItem[];
    workspace?: WorkspaceProps | null;
    uiTexts?: { ui?: Record<string, { label?: string; value?: string }> };
    errors?: Record<string, string>;
};

export type ConsoleNavItem = {
    label: string;
    href: string;
    icon: React.ComponentType<{ className?: string }>;
    group: string;
    /** Canonical catalog permission required to SEE this entry (UX only). */
    permission?: string;
};
