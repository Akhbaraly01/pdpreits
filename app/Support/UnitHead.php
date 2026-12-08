<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Resolves the officer in charge of a geographic unit.
 *
 * Used by the public unit pages (state / LGA / ward / polling unit) so the
 * head's phone number is always visible on that unit's dashboard, letting
 * anyone at that level reach the person above them immediately.
 */
class UnitHead
{
    /**
     * Roles that can be considered "in charge" of a unit, most senior first.
     *
     * @var array<string, list<UserRole>>
     */
    private const LEVEL_ROLES = [
        'state' => [UserRole::StateAdmin, UserRole::Admin, UserRole::SuperAdmin],
        'lga' => [UserRole::LgaAdmin, UserRole::StateAdmin],
        'ward' => [UserRole::SuperAgent, UserRole::LgaAdmin],
        'polling_unit' => [UserRole::Agent, UserRole::SuperAgent],
    ];

    /**
     * Head of a state, matched by state_id.
     *
     * @return array{name: string, role: string, role_label: string, phone: string|null, email: string|null}|null
     */
    public static function forState(?int $stateId): ?array
    {
        if ($stateId === null) {
            return null;
        }

        return self::resolve('state', fn ($q) => $q->where('state_id', $stateId));
    }

    /**
     * Head of an LGA, matched by lga_id.
     *
     * @return array{name: string, role: string, role_label: string, phone: string|null, email: string|null}|null
     */
    public static function forLga(?int $lgaId): ?array
    {
        if ($lgaId === null) {
            return null;
        }

        return self::resolve('lga', fn ($q) => $q->where('lga_id', $lgaId));
    }

    /**
     * Head of a ward, matched by ward_id.
     *
     * @return array{name: string, role: string, role_label: string, phone: string|null, email: string|null}|null
     */
    public static function forWard(?int $wardId): ?array
    {
        if ($wardId === null) {
            return null;
        }

        return self::resolve('ward', fn ($q) => $q->where('ward_id', $wardId));
    }

    /**
     * Head of a polling unit, matched by polling_unit_id.
     *
     * @return array{name: string, role: string, role_label: string, phone: string|null, email: string|null}|null
     */
    public static function forPollingUnit(?int $pollingUnitId): ?array
    {
        if ($pollingUnitId === null) {
            return null;
        }

        return self::resolve('polling_unit', fn ($q) => $q->where('polling_unit_id', $pollingUnitId));
    }

    /**
     * Find the most senior active officer for a level, honouring the constraint.
     *
     * @param  callable(\Illuminate\Database\Eloquent\Builder<User>): \Illuminate\Database\Eloquent\Builder<User>  $constrain
     * @return array{name: string, role: string, role_label: string, phone: string|null, email: string|null}|null
     */
    private static function resolve(string $level, callable $constrain): ?array
    {
        $roles = self::LEVEL_ROLES[$level] ?? [];

        if ($roles === []) {
            return null;
        }

        foreach ($roles as $role) {
            $query = User::query()
                ->where('role', $role->value)
                ->where('status', 'active');

            $constrain($query);

            $head = $query->orderBy('id')->first();

            if ($head !== null) {
                return self::payload($head);
            }
        }

        return null;
    }

    /**
     * @return array{name: string, role: string, role_label: string, phone: string|null, email: string|null}
     */
    private static function payload(User $head): array
    {
        return [
            'name' => $head->fullName(),
            'role' => $head->role->value,
            'role_label' => $head->role->label(),
            'phone' => $head->phone,
            'email' => $head->email,
        ];
    }
}
