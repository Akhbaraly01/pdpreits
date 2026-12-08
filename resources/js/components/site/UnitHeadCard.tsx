import { Badge } from '@/components/ui/Badge';
import { Phone, Mail, MessageCircle, UserRound } from 'lucide-react';

export type UnitHeadContact = {
    name: string;
    role: string;
    role_label: string;
    phone: string | null;
    email: string | null;
};

function telHref(phone: string): string {
    return `tel:${phone.replace(/[^\d+]/g, '')}`;
}

function waHref(phone: string): string {
    const digits = phone.replace(/[^\d]/g, '');
    return `https://wa.me/${digits.replace(/^0/, '234')}`;
}

/**
 * Public "officer in charge" strip shown on every unit page
 * (state / LGA / ward / polling unit) so anyone on that page can reach
 * the head directly with information or a suggestion.
 */
export function UnitHeadCard({ head, level }: { head: UnitHeadContact | null; level: string }) {
    if (!head) {
        return (
            <div className="glass rounded-3xl p-5">
                <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted">
                    <UserRound className="h-3.5 w-3.5" />
                    {level} officer in charge
                </p>
                <p className="mt-2 text-sm text-muted">
                    No officer has been assigned to this {level.toLowerCase()} yet.
                </p>
            </div>
        );
    }

    return (
        <div className="glass rounded-3xl p-5">
            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-center gap-3">
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary/10">
                        <UserRound className="h-5 w-5 text-primary" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                            {level} officer in charge
                        </p>
                        <p className="truncate font-semibold text-foreground">{head.name}</p>
                        <Badge tone="primary" size="sm">
                            {head.role_label}
                        </Badge>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {head.phone ? (
                        <>
                            <a
                                href={telHref(head.phone)}
                                className="inline-flex items-center gap-1.5 rounded-full bg-primary px-3.5 py-2 text-xs font-semibold text-primary-foreground"
                            >
                                <Phone className="h-3.5 w-3.5" />
                                {head.phone}
                            </a>
                            <a
                                href={waHref(head.phone)}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3.5 py-2 text-xs font-semibold text-foreground"
                            >
                                <MessageCircle className="h-3.5 w-3.5" />
                                WhatsApp
                            </a>
                        </>
                    ) : (
                        <span className="text-xs text-muted">No phone number on record</span>
                    )}
                    {head.email && (
                        <a
                            href={`mailto:${head.email}`}
                            className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3.5 py-2 text-xs font-semibold text-foreground"
                        >
                            <Mail className="h-3.5 w-3.5" />
                            Email
                        </a>
                    )}
                </div>
            </div>
        </div>
    );
}
