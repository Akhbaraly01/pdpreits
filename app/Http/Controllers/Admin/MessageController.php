<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Two-way messaging inside the command chain. Every conversation is
 * authorised against the hierarchy: only an officer and their direct
 * reports (in either direction) may exchange messages.
 */
class MessageController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $partnerId = (int) $request->query('with', 0);
        $partner = $partnerId > 0 ? User::query()->find($partnerId) : null;

        if ($partner !== null && ! $this->canMessage($user, $partner)) {
            abort(403, 'You can only message officers in your command chain.');
        }

        $involving = Message::query()
            ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $partnerIds = $involving
            ->map(fn (Message $m) => $m->sender_id === $user->id ? $m->recipient_id : $m->sender_id)
            ->unique()
            ->values();

        $partners = User::query()->whereKey($partnerIds)->get()->keyBy('id');

        $conversations = $partnerIds->map(function (int $id) use ($involving, $partners, $user): ?array {
            $person = $partners->get($id);
            if ($person === null) {
                return null;
            }

            $thread = $involving->filter(fn (Message $m) => $m->sender_id === $id || $m->recipient_id === $id);
            $last = $thread->first();

            return [
                'user' => $this->person($person),
                'last_message' => $last?->body,
                'last_at' => $last?->created_at?->toIso8601String(),
                'unread' => $thread->where('recipient_id', $user->id)->whereNull('read_at')->count(),
            ];
        })->filter()->values()->all();

        $thread = [];
        if ($partner !== null) {
            Message::query()
                ->where('sender_id', $partner->id)
                ->where('recipient_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            $thread = Message::query()
                ->where(fn ($q) => $q->where('sender_id', $user->id)->where('recipient_id', $partner->id))
                ->orWhere(fn ($q) => $q->where('sender_id', $partner->id)->where('recipient_id', $user->id))
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit(200)
                ->get()
                ->map(fn (Message $m) => [
                    'id' => $m->id,
                    'sender_id' => $m->sender_id,
                    'recipient_id' => $m->recipient_id,
                    'body' => $m->body,
                    'read_at' => $m->read_at?->toIso8601String(),
                    'created_at' => $m->created_at?->toIso8601String(),
                ])
                ->all();
        }

        return Inertia::render('admin/messages', [
            'conversations' => $conversations,
            'activeUser' => $partner === null ? null : $this->person($partner),
            'thread' => $thread,
            'contacts' => $this->contacts($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'body' => ['required', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', 'exists:messages,id'],
        ]);

        $recipient = User::query()->findOrFail($data['recipient_id']);
        abort_unless($this->canMessage($user, $recipient), 403, 'You can only message officers in your command chain.');

        $message = Message::create([
            'sender_id' => $user->id,
            'recipient_id' => $recipient->id,
            'parent_id' => $data['parent_id'] ?? null,
            'body' => $data['body'],
        ]);

        // Audit metadata only — never the message body itself.
        AuditLogger::record(
            'admin.message_sent',
            $message,
            null,
            [
                'recipient_id' => $recipient->id,
                'parent_id' => $data['parent_id'] ?? null,
                'body_length' => mb_strlen($data['body']),
            ],
            $user->id,
        );

        return redirect()
            ->route('admin.messages', ['with' => $recipient->id])
            ->with('success', 'Message sent.');
    }

    private function canMessage(User $sender, User $recipient): bool
    {
        if ($sender->id === $recipient->id) {
            return false;
        }

        if ($sender->isSuperAdmin() || $recipient->isSuperAdmin()) {
            return true;
        }

        if ($sender->hierarchy()->isNational() || $recipient->hierarchy()->isNational()) {
            return true;
        }

        if ($sender->hierarchy()->reports()->pluck('id')->contains($recipient->id)) {
            return true;
        }

        return $recipient->hierarchy()->reports()->pluck('id')->contains($sender->id);
    }

    /**
     * Direct reports plus the officer immediately above, so a conversation
     * can start in either direction.
     *
     * @return array<int, array<string, mixed>>
     */
    private function contacts(User $user): array
    {
        $people = $user->hierarchy()->reports()->take(50);

        $upward = match ($user->hierarchy()->level()) {
            'polling_unit' => User::query()->where('role', UserRole::SuperAgent->value)->where('ward_id', $user->ward_id),
            'ward' => User::query()->where('role', UserRole::LgaAdmin->value)->where('lga_id', $user->lga_id),
            'lga' => User::query()->where('role', UserRole::StateAdmin->value)->where('state_id', $user->state_id),
            'state' => User::query()->whereIn('role', [UserRole::SuperAdmin->value, UserRole::Admin->value]),
            default => User::query()->whereIn('role', [UserRole::SuperAdmin->value, UserRole::Admin->value]),
        };

        return $people
            ->concat($upward->where('id', '!=', $user->id)->limit(10)->get())
            ->unique('id')
            ->reject(fn (User $u) => $u->id === $user->id)
            ->take(60)
            ->map(fn (User $u) => $this->person($u))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function person(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->fullName(),
            'initials' => $user->initials(),
            'role' => $user->role?->value,
            'role_label' => $user->role?->label(),
            'phone' => $user->phone,
            'whatsapp_phone' => $user->whatsapp_phone,
            'email' => $user->email,
            'scope' => $user->scopeLabel(),
        ];
    }
}
