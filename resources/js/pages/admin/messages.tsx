import { Head, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Mail, MessageSquare, Phone, Send } from 'lucide-react';
import type { SharedProps } from '@/types';

type Person = {
    id: number;
    name: string;
    initials: string;
    role: string | null;
    role_label: string | null;
    phone: string | null;
    whatsapp_phone: string | null;
    email: string | null;
    scope: string;
};

type Conversation = {
    user: Person;
    last_message: string | null;
    last_at: string | null;
    unread: number;
};

type ThreadMessage = {
    id: number;
    sender_id: number;
    recipient_id: number;
    body: string;
    read_at: string | null;
    created_at: string | null;
};

type Props = {
    conversations: Conversation[];
    activeUser: Person | null;
    thread: ThreadMessage[];
    contacts: Person[];
};

function telHref(phone: string | null): string | undefined {
    if (!phone) return undefined;
    return `tel:${phone.replace(/[^\d+]/g, '')}`;
}

function waHref(phone: string | null): string | undefined {
    if (!phone) return undefined;
    const digits = phone.replace(/[^\d]/g, '');
    return `https://wa.me/${digits.replace(/^0/, '234')}`;
}

function timeLabel(value: string | null): string {
    if (!value) return '';
    return new Intl.DateTimeFormat('en-NG', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}

export default function AdminMessages({ conversations, activeUser, thread, contacts }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const currentUserId = auth.user?.id ?? 0;
    const form = useForm({ body: '' });

    const openWith = (id: number) => {
        router.get('/admin/messages', { with: id }, { preserveScroll: true, preserveState: true });
    };

    const send = () => {
        if (!activeUser || form.data.body.trim() === '') return;
        form.post('/admin/messages', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <AdminLayout title="Messages">
            <Head title="Messages" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Command</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Messages</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Two-way messaging between an officer and the people directly above or below them in the command
                    chain. Every thread is authorised server-side.
                </p>
            </div>

            <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
                <div className="glass min-w-0 rounded-3xl p-4">
                    <h2 className="flex items-center gap-2 px-2 text-sm font-semibold text-foreground">
                        <MessageSquare className="h-4 w-4" /> Conversations
                    </h2>
                    <ul className="mt-3 max-h-72 space-y-1 overflow-y-auto">
                        {conversations.map((conversation) => (
                            <li key={conversation.user.id}>
                                <button
                                    type="button"
                                    onClick={() => openWith(conversation.user.id)}
                                    className={`flex w-full items-start gap-2.5 rounded-xl px-2.5 py-2 text-left transition hover:bg-foreground/5 ${
                                        activeUser?.id === conversation.user.id ? 'bg-primary/10' : ''
                                    }`}
                                >
                                    <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                        {conversation.user.initials}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex items-center justify-between gap-2">
                                            <span className="truncate text-sm font-medium text-foreground">
                                                {conversation.user.name}
                                            </span>
                                            {conversation.unread > 0 && (
                                                <Badge tone="warning" size="sm">
                                                    {conversation.unread}
                                                </Badge>
                                            )}
                                        </span>
                                        <span className="block truncate text-xs text-muted-foreground">
                                            {conversation.last_message ?? 'No messages yet'}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        ))}
                        {conversations.length === 0 && (
                            <li className="px-2 py-3 text-sm text-muted-foreground">No conversations yet.</li>
                        )}
                    </ul>

                    <h2 className="mt-5 flex items-center gap-2 px-2 text-sm font-semibold text-foreground">
                        <Mail className="h-4 w-4" /> Start a conversation
                    </h2>
                    <ul className="mt-3 max-h-72 space-y-1 overflow-y-auto">
                        {contacts.map((contact) => (
                            <li key={contact.id}>
                                <button
                                    type="button"
                                    onClick={() => openWith(contact.id)}
                                    className="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-2 text-left transition hover:bg-foreground/5"
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm font-medium text-foreground">
                                            {contact.name}
                                        </span>
                                        <span className="block truncate text-xs text-muted-foreground">
                                            {contact.role_label} · {contact.scope}
                                        </span>
                                    </span>
                                    <Send className="h-3.5 w-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                </button>
                            </li>
                        ))}
                        {contacts.length === 0 && (
                            <li className="px-2 py-3 text-sm text-muted-foreground">
                                No chain contacts are assigned yet.
                            </li>
                        )}
                    </ul>
                </div>

                <div className="glass flex min-h-[420px] min-w-0 flex-col rounded-3xl p-4">
                    {activeUser ? (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 px-2 pb-3">
                                <div>
                                    <p className="text-sm font-semibold text-foreground">{activeUser.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {activeUser.role_label} · {activeUser.scope}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    {activeUser.phone && (
                                        <a
                                            href={telHref(activeUser.phone)}
                                            className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary"
                                        >
                                            <Phone className="h-3 w-3" aria-hidden="true" />
                                            {activeUser.phone}
                                        </a>
                                    )}
                                    {(activeUser.whatsapp_phone || activeUser.phone) && (
                                        <a
                                            href={waHref(activeUser.whatsapp_phone ?? activeUser.phone)}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 rounded-full border border-border px-2.5 py-1 text-xs font-semibold text-foreground"
                                        >
                                            WhatsApp
                                        </a>
                                    )}
                                </div>
                            </div>

                            <div className="flex-1 space-y-3 overflow-y-auto px-2 py-4">
                                {thread.map((message) => {
                                    const mine = message.sender_id === currentUserId;
                                    return (
                                        <div key={message.id} className={`flex ${mine ? 'justify-end' : 'justify-start'}`}>
                                            <div
                                                className={`max-w-[85%] rounded-2xl px-3.5 py-2 text-sm ${
                                                    mine
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'bg-foreground/5 text-foreground'
                                                }`}
                                            >
                                                <p className="whitespace-pre-wrap break-words">{message.body}</p>
                                                <p className={`mt-1 text-[10px] ${mine ? 'text-primary-foreground/70' : 'text-muted-foreground'}`}>
                                                    {timeLabel(message.created_at)}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                                {thread.length === 0 && (
                                    <p className="py-8 text-center text-sm text-muted-foreground">
                                        No messages yet. Say hello to {activeUser.name}.
                                    </p>
                                )}
                            </div>

                            <div className="border-t border-border/60 px-2 pt-3">
                                <label htmlFor="message-body" className="sr-only">
                                    Message
                                </label>
                                <textarea
                                    id="message-body"
                                    rows={3}
                                    value={form.data.body}
                                    onChange={(event) => form.setData('body', event.target.value)}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter' && !event.shiftKey) {
                                            event.preventDefault();
                                            send();
                                        }
                                    }}
                                    placeholder={`Message ${activeUser.name}...`}
                                    className="w-full resize-none rounded-xl border border-border bg-card px-3 py-2 text-sm text-foreground shadow-sm focus:outline-none focus:ring-2 focus:ring-primary/30"
                                />
                                {form.errors.body && <p className="mt-1 text-xs text-danger">{form.errors.body}</p>}
                                <div className="mt-2 flex items-center justify-between">
                                    <p className="text-xs text-muted-foreground">Enter sends · Shift+Enter adds a line</p>
                                    <Button type="button" onClick={send} disabled={form.processing || form.data.body.trim() === ''}>
                                        <Send className="mr-1.5 h-4 w-4" aria-hidden="true" />
                                        Send
                                    </Button>
                                </div>
                            </div>
                        </>
                    ) : (
                        <div className="flex flex-1 flex-col items-center justify-center gap-2 text-center">
                            <MessageSquare className="h-8 w-8 text-muted-foreground" aria-hidden="true" />
                            <p className="text-sm font-medium text-foreground">Select a conversation</p>
                            <p className="max-w-sm text-sm text-muted-foreground">
                                Choose an existing thread or a contact from your chain to start messaging.
                            </p>
                        </div>
                    )}
                </div>
            </div>
        </AdminLayout>
    );
}
