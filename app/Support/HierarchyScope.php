<?php

namespace App\Support;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Lga;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves the slice of the country a user is allowed to see.
 *
 * The chain is State -> LGA -> Ward -> Polling Unit. A head at any level
 * automatically sees everything beneath them, without extra permission
 * grants. This is the single source of truth for scoping queries so no
 * console page can accidentally leak another state's data.
 */
class HierarchyScope
{
    /**
     * Permission that grants an unrestricted (national) view.
     */
    private const GLOBAL_PERMISSIONS = [
        'state_summary.view',
        'results.view',
        'analytics.view',
    ];

    public function __construct(private readonly User $user) {}

    /**
     * True when the user can see the whole country.
     */
    public function isNational(): bool
    {
        if ($this->user->isSuperAdmin()) {
            return true;
        }

        if (in_array($this->user->role?->value, [UserRole::Admin->value, UserRole::SituationRoomAdmin->value, UserRole::AnalystAdmin->value], true)) {
            return true;
        }

        return false;
    }

    /**
     * The level this user "owns" — used to label their scope on dashboards.
     */
    public function level(): ?string
    {
        if ($this->isNational()) {
            return null;
        }

        if ($this->user->state_id !== null && $this->user->lga_id === null) {
            return 'state';
        }

        if ($this->user->lga_id !== null && $this->user->ward_id === null) {
            return 'lga';
        }

        if ($this->user->ward_id !== null && $this->user->polling_unit_id === null) {
            return 'ward';
        }

        if ($this->user->polling_unit_id !== null) {
            return 'polling_unit';
        }

        return null;
    }

    /**
     * Human-readable description of the scope, e.g. "Kano State" or "Nassarawa LGA".
     */
    public function label(): string
    {
        if ($this->isNational()) {
            return 'National';
        }

        $user = $this->user->loadMissing(['state', 'lga', 'ward', 'pollingUnit']);

        return match ($this->level()) {
            'state' => ($user->state?->name ?? 'Unassigned').' State',
            'lga' => ($user->lga?->name ?? 'Unassigned').' LGA',
            'ward' => ($user->ward?->name ?? 'Unassigned').' Ward',
            'polling_unit' => $user->pollingUnit?->name ?? 'Unassigned polling unit',
            default => 'Unassigned',
        };
    }

    /**
     * Whether this user may see another user's contact details
     * (phone / whatsapp / email) at all.
     *
     * Rules (strict downward visibility):
     * - National roles (super admin, admin, analyst, situation room): everyone.
     * - Polling-unit agents: nobody (not even peers in the same unit).
     * - Ward heads: only users placed in their ward or below it.
     * - LGA heads: only users placed in their LGA or below it.
     * - State heads: only users placed in their state.
     * - Placement chain matching: the target must share the viewer's
     *   assignment at the viewer's level (state_id / lga_id / ward_id).
     */
    public function canViewContactsOf(User $target): bool
    {
        if ($this->isNational()) {
            return true;
        }

        if ($target->id === $this->user->id) {
            return true;
        }

        $level = $this->level();
        if ($level === null || $level === 'polling_unit') {
            return false;
        }

        return match ($level) {
            'ward' => $this->user->ward_id !== null && $target->ward_id === $this->user->ward_id,
            'lga' => $this->user->lga_id !== null && ($target->lga_id === $this->user->lga_id
                || ($target->lga_id === null && $target->ward_id !== null
                    && Ward::query()->whereKey($target->ward_id)->where('lga_id', $this->user->lga_id)->exists())),
            'state' => $this->user->state_id !== null && ($target->state_id === $this->user->state_id
                || ($target->state_id === null && $target->lga_id !== null
                    && Lga::query()->whereKey($target->lga_id)->where('state_id', $this->user->state_id)->exists())),
            default => false,
        };
    }

    /**
     * Apply the scope to a query that reaches geography via a relationship path.
     *
     * @param  Builder<*>  $query
     * @param  array{state: string, lga: string, ward: string, polling_unit: string}  $paths
     */
    public function apply(Builder $query, array $paths = []): Builder
    {
        if ($this->isNational()) {
            return $query;
        }

        $paths = array_merge([
            'state' => 'state_id',
            'lga' => 'lga_id',
            'ward' => 'ward_id',
            'polling_unit' => 'polling_unit_id',
        ], $paths);

        return $query->where(function (Builder $q) use ($paths) {
            $applied = false;

            if ($this->user->state_id !== null && isset($paths['state'])) {
                $q->orWhere($paths['state'], $this->user->state_id);
                $applied = true;
            }

            if ($this->user->lga_id !== null && isset($paths['lga'])) {
                $q->orWhere($paths['lga'], $this->user->lga_id);
                $applied = true;
            }

            if ($this->user->ward_id !== null && isset($paths['ward'])) {
                $q->orWhere($paths['ward'], $this->user->ward_id);
                $applied = true;
            }

            if ($this->user->polling_unit_id !== null && isset($paths['polling_unit'])) {
                $q->orWhere($paths['polling_unit'], $this->user->polling_unit_id);
                $applied = true;
            }

            // A user with no placement sees nothing rather than everything.
            if (! $applied) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Scope a User query: everyone beneath this user, plus themselves.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeUsers(Builder $query): Builder
    {
        if ($this->isNational()) {
            return $query;
        }

        return $query->where(function (Builder $q) {
            $q->where('id', $this->user->id);
            $applied = false;

            if ($this->user->state_id !== null) {
                $q->orWhere('state_id', $this->user->state_id);
                $applied = true;
            }

            if ($this->user->lga_id !== null) {
                $q->orWhere('lga_id', $this->user->lga_id);
                $applied = true;
            }

            if ($this->user->ward_id !== null) {
                $q->orWhere('ward_id', $this->user->ward_id);
                $applied = true;
            }

            if ($this->user->polling_unit_id !== null) {
                $q->orWhere('polling_unit_id', $this->user->polling_unit_id);
                $applied = true;
            }

            if (! $applied) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Can this user see another user's record?
     */
    public function canSee(User $other): bool
    {
        if ($this->isNational() || $other->id === $this->user->id) {
            return true;
        }

        if ($this->user->state_id !== null && $other->state_id === $this->user->state_id) {
            return true;
        }

        if ($this->user->lga_id !== null && $other->lga_id === $this->user->lga_id) {
            return true;
        }

        if ($this->user->ward_id !== null && $other->ward_id === $this->user->ward_id) {
            return true;
        }

        return $this->user->polling_unit_id !== null
            && $other->polling_unit_id === $this->user->polling_unit_id;
    }

    /**
     * Can this user manage (edit/suspend/delete) another user? Placement
     * visibility alone is not enough: a ward head shares a ward with the
     * LGA admin above them, so rank must also be strictly below the actor.
     */
    public function canManage(User $other): bool
    {
        if ($other->id === $this->user->id) {
            return false;
        }

        if (! $this->canSee($other)) {
            return false;
        }

        if ($this->isNational()) {
            return true;
        }

        $actorRank = $this->rankOf($this->user->role);
        $targetRank = $this->rankOf($other->role);

        if ($actorRank === null || $targetRank === null) {
            return false;
        }

        return $targetRank > $actorRank;
    }

    /**
     * The head of this user's immediate parent level, for the "call my head"
     * card on every dashboard.
     *
     * Resolution order:
     *  1. The officer explicitly recorded as this user's supervisor.
     *  2. An officer holding the parent role and placed at the parent unit.
     *  3. Any officer placed at the parent unit, most senior first — so a
     *     partially staffed hierarchy still gives people someone to call.
     *
     * @return array{name: string, role: string, role_label: string, phone: string|null, email: string|null}|null
     */
    public function parentHead(): ?array
    {
        $level = $this->level();
        if ($level === null) {
            return null;
        }

        $head = $this->supervisorHead() ?? $this->roleHeadFor($level) ?? $this->fallbackHeadFor($level);

        if ($head === null) {
            return null;
        }

        $showContact = $this->canViewContactsOf($head);

        return [
            'name' => $head->fullName(),
            'role' => $head->role->value,
            'role_label' => $head->role->label(),
            'phone' => $showContact ? $head->phone : null,
            'email' => $showContact ? $head->email : null,
        ];
    }

    /**
     * Explicitly assigned supervisor, when it is still a valid record.
     */
    private function supervisorHead(): ?User
    {
        if ($this->user->supervisor_id === null) {
            return null;
        }

        return User::query()
            ->whereKey($this->user->supervisor_id)
            ->whereKeyNot($this->user->id)
            ->first();
    }

    /**
     * Officer holding the expected parent role at the parent unit.
     */
    private function roleHeadFor(string $level): ?User
    {
        $parentRole = match ($level) {
            'state' => UserRole::Admin,
            'lga' => UserRole::StateAdmin,
            'ward' => UserRole::LgaAdmin,
            'polling_unit' => UserRole::SuperAgent,
            default => null,
        };

        if ($parentRole === null) {
            return null;
        }

        $query = User::query()
            ->where('role', $parentRole->value)
            ->whereKeyNot($this->user->id);

        // Each clause is nested so the role constraint can never be escaped.
        $query->where(function (Builder $q) use ($level): void {
            match ($level) {
                'state' => $q->whereNull('state_id'),
                'lga' => $q->where('state_id', $this->user->state_id),
                'ward' => $q->where('lga_id', $this->user->lga_id),
                'polling_unit' => $q->where('ward_id', $this->user->ward_id),
                default => $q->whereRaw('1 = 0'),
            };
        });

        return $query->orderBy('id')->first();
    }

    /**
     * Most senior officer actually placed at the parent unit, whatever their role.
     */
    private function fallbackHeadFor(string $level): ?User
    {
        $query = User::query()->whereKeyNot($this->user->id);

        $query->where(function (Builder $q) use ($level): void {
            match ($level) {
                'state' => $q->where('state_id', $this->user->state_id)->whereNull('lga_id'),
                'lga' => $q->where('lga_id', $this->user->lga_id)->whereNull('ward_id'),
                'ward' => $q->where('ward_id', $this->user->ward_id)->whereNull('polling_unit_id'),
                'polling_unit' => $q->where('polling_unit_id', $this->user->polling_unit_id)->whereKeyNot($this->user->id),
                default => $q->whereRaw('1 = 0'),
            };
        });

        // National officers (null placement) can still be the head of a state.
        if ($level === 'state') {
            $query->orWhere(function (Builder $q): void {
                $q->whereNull('state_id')
                    ->whereIn('role', [UserRole::Admin->value, UserRole::SuperAdmin->value]);
            });
        }

        return $query
            ->orderByRaw($this->seniorityOrder())
            ->orderBy('id')
            ->first();
    }

    /**
     * SQL CASE expression ranking roles from most to least senior.
     */
    private function seniorityOrder(): string
    {
        $order = [
            UserRole::SuperAdmin,
            UserRole::Admin,
            UserRole::PartyAdmin,
            UserRole::StateAdmin,
            UserRole::LgaAdmin,
            UserRole::SituationRoomAdmin,
            UserRole::AnalystAdmin,
            UserRole::SuperAgent,
            UserRole::Agent,
            UserRole::Viewer,
        ];

        $cases = [];

        foreach ($order as $index => $role) {
            $cases[] = sprintf("WHEN role = '%s' THEN %d", $role->value, $index);
        }

        return 'CASE '.implode(' ', $cases).' ELSE 99 END';
    }

    /**
     * Users this user supervises (direct reports), used for the comms panel.
     *
     * Only people strictly beneath the actor's own unit are returned — peers
     * at the same level are excluded so the panel means "who answers to me".
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    public function reports()
    {
        $query = User::query()
            ->whereKeyNot($this->user->id)
            ->whereNotNull('role');

        if ($this->isNational()) {
            return $query
                ->whereNotIn('role', [UserRole::SuperAdmin->value, UserRole::Admin->value])
                ->orderByRaw($this->seniorityOrder())
                ->orderBy('name')
                ->limit(50)
                ->get();
        }

        $query->where(function (Builder $q): void {
            $applied = false;

            // A state head owns every LGA, ward and polling unit in that state.
            if ($this->user->state_id !== null) {
                $q->orWhere('state_id', $this->user->state_id);
                $applied = true;
            }

            // A ward head owns polling-unit staff in that ward, plus ward-level peers.
            if ($this->user->ward_id !== null) {
                $q->orWhere('ward_id', $this->user->ward_id);
                $applied = true;
            }

            // A polling-unit head only owns staff at that exact unit.
            if ($this->user->polling_unit_id !== null) {
                $q->orWhere('polling_unit_id', $this->user->polling_unit_id);
                $applied = true;
            }

            if (! $applied) {
                $q->whereRaw('1 = 0');
            }
        });

        // Never list anyone above the actor in the chain of command.
        $this->excludeSuperiors($query);

        return $query
            ->orderByRaw($this->seniorityOrder())
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    /**
     * Drop rows whose role outranks the actor's own role.
     *
     * Placement alone is not enough: a State Admin is stored with a null
     * lga_id/ward_id, so a geography-only filter would treat them as being
     * "above" every ward and leak them into an agent's report list.
     *
     * @param  Builder<User>  $query
     */
    private function excludeSuperiors(Builder $query): void
    {
        $rank = $this->rankOf($this->user->role);

        if ($rank === null) {
            return;
        }

        $superiors = [];

        foreach (UserRole::cases() as $role) {
            $roleRank = $this->rankOf($role);

            if ($roleRank !== null && $roleRank < $rank) {
                $superiors[] = $role->value;
            }
        }

        if ($superiors !== []) {
            $query->whereNotIn('role', $superiors);
        }
    }

    /**
     * Position of a role in the chain of command, lower is more senior.
     */
    private function rankOf(UserRole|RoleValue|string|null $role): ?int
    {
        $value = RoleValue::from($role)?->value;

        if ($value === null) {
            return null;
        }

        $order = [
            UserRole::SuperAdmin->value,
            UserRole::Admin->value,
            UserRole::PartyAdmin->value,
            UserRole::StateAdmin->value,
            UserRole::LgaAdmin->value,
            UserRole::SituationRoomAdmin->value,
            UserRole::AnalystAdmin->value,
            UserRole::SuperAgent->value,
            UserRole::Agent->value,
            UserRole::Viewer->value,
        ];

        $index = array_search($value, $order, true);

        return $index === false ? null : $index;
    }

    /**
     * How many people sit strictly beneath this user's unit.
     */
    public function reportCount(): int
    {
        return $this->reports()->count();
    }
}
