<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\PollingUnit;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Builder;

/**
 * Placement-based agent scoping.
 *
 * Each field agent is assigned at profile creation to exactly one level:
 * polling unit (PU agent), ward (ward agent), LGA (LGA agent) or state
 * (state agent). Submissions and collation-form uploads are accepted only
 * inside that assignment, so one agent can never file another agent's form.
 * National oversight roles (super admin, admin, analyst, situation room)
 * are unrestricted; legacy unplaced non-agent accounts keep working, while
 * unplaced agent accounts must be assigned before they can file anything.
 */
class AgentScope
{
    public static function levelFor(User $user): ?string
    {
        if ($user->polling_unit_id !== null) {
            return 'polling_unit';
        }
        if ($user->ward_id !== null) {
            return 'ward';
        }
        if ($user->lga_id !== null) {
            return 'lga';
        }
        if ($user->state_id !== null) {
            return 'state';
        }

        return null;
    }

    public static function isNational(User $user): bool
    {
        return (new HierarchyScope($user))->isNational();
    }

    public static function isAgentRole(User $user): bool
    {
        return in_array($user->role?->value, [
            UserRole::Agent->value,
            UserRole::SuperAgent->value,
        ], true);
    }

    /**
     * True when a placement is present and this polling unit sits inside it.
     */
    public static function isAssignedAgent(User $user, PollingUnit $pollingUnit): bool
    {
        $level = self::levelFor($user);
        if ($level === null) {
            return false;
        }

        $pollingUnit->loadMissing('ward.lga');

        return match ($level) {
            'polling_unit' => $user->polling_unit_id === $pollingUnit->id,
            'ward' => $user->ward_id === $pollingUnit->ward_id,
            'lga' => $user->lga_id === $pollingUnit->ward?->lga_id,
            'state' => $user->state_id === $pollingUnit->ward?->lga?->state_id,
            default => false,
        };
    }

    /**
     * Whether the user may file a result for this polling unit at all.
     */
    public static function canSubmitForPollingUnit(User $user, PollingUnit $pollingUnit): bool
    {
        if (self::isNational($user)) {
            return true;
        }

        if (self::levelFor($user) !== null) {
            return self::isAssignedAgent($user, $pollingUnit);
        }

        // Unplaced field agents must be assigned a polling unit/ward first.
        return ! self::isAgentRole($user);
    }

    /**
     * Whether the user may file the ward collation form (EC8B) for a ward.
     */
    public static function canAccessWard(User $user, Ward $ward): bool
    {
        if (self::isNational($user)) {
            return true;
        }

        $ward->loadMissing('lga');

        return match (self::levelFor($user)) {
            'ward' => $user->ward_id === $ward->id,
            'lga' => $user->lga_id === $ward->lga_id,
            'state' => $user->state_id === $ward->lga?->state_id,
            default => ! self::isAgentRole($user),
        };
    }

    /**
     * Whether the user may file the LGA collation form (EC8C) for an LGA.
     */
    public static function canAccessLga(User $user, int $lgaId, ?int $stateId): bool
    {
        if (self::isNational($user)) {
            return true;
        }

        return match (self::levelFor($user)) {
            'lga' => $user->lga_id === $lgaId,
            'state' => $user->state_id === $stateId,
            default => ! self::isAgentRole($user),
        };
    }

    /**
     * Whether the user may file the state collation form (EC8D) for a state.
     */
    public static function canAccessState(User $user, int $stateId): bool
    {
        if (self::isNational($user)) {
            return true;
        }

        return match (self::levelFor($user)) {
            'state' => $user->state_id === $stateId,
            default => ! self::isAgentRole($user),
        };
    }

    /**
     * Restrict a ResultSubmission query to the user's assigned area.
     * National users see everything; unplaced field agents see nothing.
     *
     * @param  Builder<\App\Models\ResultSubmission>  $query
     * @return Builder<\App\Models\ResultSubmission>
     */
    public static function scopeSubmissions(Builder $query, User $user): Builder
    {
        if (! self::isNational($user)) {
            $query = match (self::levelFor($user)) {
                'polling_unit' => $query->where('polling_unit_id', $user->polling_unit_id),
                'ward' => $query->whereHas('pollingUnit', fn (Builder $q) => $q->where('ward_id', $user->ward_id)),
                'lga' => $query->whereHas('pollingUnit.ward', fn (Builder $q) => $q->where('lga_id', $user->lga_id)),
                'state' => $query->whereHas('pollingUnit.ward.lga', fn (Builder $q) => $q->where('state_id', $user->state_id)),
                default => self::isAgentRole($user) ? $query->whereRaw('1 = 0') : $query,
            };
        }

        // Explicit permission scopes (set by a super admin in the RBAC
        // console) intersect placement scoping, including for national
        // roles. Super admin is always global inside the resolver.
        return app(ScopeResolver::class)->applyToQuery($query, $user, \App\Enums\Permission::SubmissionsView->value, [
            'state' => 'pollingUnit.ward.lga.state_id',
            'lga' => 'pollingUnit.ward.lga_id',
            'ward' => 'pollingUnit.ward_id',
            'polling_unit' => 'polling_unit_id',
            'own' => 'submitted_by',
        ]);
    }

    public static function rejectionMessage(User $user): string
    {
        $level = self::levelFor($user);

        if (self::isAgentRole($user) && $level === null) {
            return 'Your agent profile has no polling-unit assignment yet. Ask a super admin to assign you during enrollment before submitting results.';
        }

        return 'This polling unit is outside your assigned area. Agents can only submit results for their assigned polling unit, ward, LGA or state.';
    }
}
