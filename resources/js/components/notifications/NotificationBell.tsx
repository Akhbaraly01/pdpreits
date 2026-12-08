import { useState } from 'react';
import { Bell, Clock, CheckCircle2, AlertTriangle } from 'lucide-react';

interface NotificationItem {
    id: string;
    title: string;
    description: string;
    time: string;
    read: boolean;
    type: 'info' | 'success' | 'warning' | 'error';
}

export function NotificationBell() {
    const [open, setOpen] = useState(false);

    const notifications: NotificationItem[] = [
        {
            id: '1',
            title: 'New submission pending review',
            description: 'Lagos - Ikeja PU AKINREMI needs verification',
            time: '5 min ago',
            read: false,
            type: 'warning',
        },
        {
            id: '2',
            title: 'EC8A form uploaded',
            description: 'Polling unit results submitted for Ward 01',
            time: '1 hour ago',
            read: true,
            type: 'success',
        },
        {
            id: '3',
            title: 'Agent assignment updated',
            description: 'New field agent assigned to Kano State',
            time: '3 hours ago',
            read: true,
            type: 'info',
        },
    ];

    const unreadCount = notifications.filter((n) => !n.read).length;

    const typeIcon: Record<string, typeof Bell> = {
        info: Bell,
        success: CheckCircle2,
        warning: AlertTriangle,
        error: AlertTriangle,
    };

    return (
        <div className="relative">
            <button
                type="button"
                onClick={() => setOpen(!open)}
                className="-m-1.5 flex h-8 w-8 items-center justify-center rounded-full p-1.5 text-foreground hover:bg-foreground/10"
                aria-label="Notifications"
                aria-expanded={open}
            >
                <Bell className="h-5 w-5" />
                {unreadCount > 0 && (
                    <span className="absolute top-1 right-1 inline-flex h-3 w-3 items-center justify-center rounded-full bg-red-500 text-white text-[10px] font-bold">
                        {unreadCount}
                    </span>
                )}
            </button>

            {open && (
                <div className="absolute right-0 z-20 mt-2 w-72 origin-top-right rounded-xl border border-border/60 bg-card py-1 shadow-xl">
                    <div className="flex items-center justify-between px-4 py-2 border-b border-border/60">
                        <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                            Notifications
                        </p>
                        {unreadCount > 0 && (
                            <button
                                type="button"
                                onClick={() => {}}
                                className="text-xs text-primary hover:text-primary/80 underline"
                            >
                                Mark all as read
                            </button>
                        )}
                    </div>
                    <div className="divide-y divide-border/60">
                        {notifications.length === 0 ? (
                            <div className="px-4 py-4 text-center text-sm text-muted-foreground">
                                No notifications
                            </div>
                        ) : (
                            notifications.map((n) => (
                                <button
                                    key={n.id}
                                    onClick={() => {}}
                                    className={`flex items-center gap-3 px-4 py-3 transition hover:bg-muted/50 ${
                                        !n.read ? 'bg-blue-50/50' : ''
                                    }`}
                                >
                                    <div className="shrink-0">
                                        {n.type === 'warning' ? (
                                            <AlertTriangle className="h-4 w-4 text-amber-500" />
                                        ) : n.type === 'success' ? (
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                        ) : n.type === 'error' ? (
                                            <AlertTriangle className="h-4 w-4 text-red-500" />
                                        ) : (
                                            <Bell className="h-4 w-4 text-blue-500" />
                                        )}
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-medium text-foreground truncate">{n.title}</p>
                                        <p className="text-xs text-muted-foreground truncate">{n.description}</p>
                                        <p className="text-[10px] text-muted-foreground">{n.time}</p>
                                    </div>
                                    {!n.read && (
                                        <div className="flex h-2 w-2 items-center justify-center rounded-full bg-blue-500 shrink-0" />
                                    )}
                                </button>
                            ))
                        )}
                    </div>
                    <div className="border-t border-border/60 px-4 py-2">
                        <button
                            type="button"
                            onClick={() => {}}
                            className="flex w-full items-center justify-center gap-2 px-4 py-2 text-sm text-primary hover:bg-primary/50 rounded-lg"
                        >
                            <Clock className="h-4 w-4" />
                            View all notifications
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
