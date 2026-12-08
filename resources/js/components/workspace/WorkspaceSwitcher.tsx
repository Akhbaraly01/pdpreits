import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Link, router } from '@inertiajs/react';
import { Monitor, Globe, Shield, Layout, BarChart3, CreditCard, Settings } from 'lucide-react';
import type { WorkspaceProps } from '@/types';

interface WorkspaceSwitcherProps {
    workspace?: WorkspaceProps | null;
}

export function WorkspaceSwitcher({ workspace }: WorkspaceSwitcherProps) {
    const [open, setOpen] = useState(false);
    const page = usePage<{ auth?: { user?: { role?: string; role_label?: string } } }>();

    const currentRole = page.props.auth?.user?.role ?? '';
    const currentRoleLabel = page.props.auth?.user?.role_label ?? 'Unknown';

    const workspaces = [
        { label: 'Super Admin', role: 'super_admin', href: '/admin/dashboard', icon: Shield, description: 'Full system control' },
        { label: 'Admin', role: 'admin', href: '/admin/dashboard', icon: Settings, description: 'Manage elections, users, parties' },
        { label: 'Party Admin', role: 'party_admin', href: '/admin/parties', icon: CreditCard, description: 'Manage party results' },
        { label: 'Analyst Admin', role: 'analyst_admin', href: '/admin/analytics', icon: BarChart3, description: 'View analytics and reports' },
        { label: 'State Admin', role: 'state_admin', href: '/admin/states', icon: Layout, description: 'State summary EC8D' },
        { label: 'LGA Admin', role: 'lga_admin', href: '/admin/lgas', icon: Layout, description: 'LGA summary EC8C' },
        { label: 'Situation Room Admin', role: 'situation_room_admin', href: '/situation-room', icon: Shield, description: 'Review submissions' },
        { label: 'Super Agent', role: 'super_agent', href: '/submission/create', icon: Globe, description: 'Manage ward agents' },
        { label: 'Agent', role: 'agent', href: '/submission/create', icon: Globe, description: 'Upload EC8A results' },
        { label: 'Viewer', role: 'viewer', href: '/admin/dashboard', icon: Globe, description: 'View-only access' },
    ];

    return (
        <div className="relative">
            <button
                type="button"
                onClick={() => setOpen(!open)}
                className="-m-1.5 flex h-8 w-8 items-center justify-center rounded-full p-1.5 text-foreground hover:bg-foreground/10"
                aria-label="Switch workspace"
                aria-expanded={open}
            >
                <Monitor className="h-5 w-5" />
            </button>

            {open && (
                <div className="absolute right-0 z-20 mt-2 w-64 origin-top-right rounded-xl border border-border/60 bg-card py-1 shadow-lg">
                    <p className="px-4 py-2 text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                        Workspaces
                    </p>
                    <div className="border-t border-border/60">
                        {workspaces.map((ws) => (
                            <Link
                                key={ws.role}
                                href={ws.href}
                                onClick={() => {
                                    setOpen(false);
                                    router.get(ws.href);
                                }}
                                className={`flex items-center gap-3 rounded-xl px-4 py-2.5 text-sm font-medium transition ${
                                    ws.role === currentRole
                                        ? 'bg-primary/10 text-primary'
                                        : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'
                                }`}
                            >
                                <ws.icon className="h-5 w-5 shrink-0" />
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-foreground">{ws.label}</p>
                                    <p className="truncate text-[10px] text-muted">{ws.description}</p>
                                </div>
                                <span className="text-[10px] font-semibold text-muted-foreground">
                                    {currentRole === ws.role ? 'Current' : ''}
                                </span>
                            </Link>
                        ))}
                    </div>
                </div>
            )}
        </div>
    );
}
