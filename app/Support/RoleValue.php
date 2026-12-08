<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Role;

/**
 * Value object wrapping a user's role string. Built-in roles defer to the
 * UserRole enum; custom roles (registered in the `roles` table or legacy
 * role_permissions slugs) get sensible console defaults.
 */
final readonly class RoleValue
{
    public function __construct(
        public string $value,
        public ?UserRole $enum = null,
    ) {}

    public static function from(string|UserRole|self|null $role): ?self
    {
        if ($role instanceof self) {
            return $role;
        }

        if ($role instanceof UserRole) {
            return new self($role->value, $role);
        }

        if ($role === null || $role === '') {
            return null;
        }

        return new self($role, UserRole::tryFrom($role));
    }

    public function isCore(): bool
    {
        return $this->enum !== null;
    }

    public function isCustom(): bool
    {
        return $this->enum === null;
    }

    public function label(): string
    {
        return $this->enum?->label()
            ?? Role::labelFor($this->value);
    }

    public function isSuperAdmin(): bool
    {
        return $this->enum === UserRole::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return $this->enum !== null && $this->enum->isAdmin();
    }

    public function canAccessAdmin(): bool
    {
        return $this->enum?->canAccessAdmin() ?? true;
    }

    public function canAccessSituationRoom(): bool
    {
        return $this->enum !== null && $this->enum->canAccessSituationRoom();
    }

    public function canVerify(): bool
    {
        return $this->enum !== null && $this->enum->canVerify();
    }

    public function canManageUsers(): bool
    {
        return $this->enum !== null && $this->enum->canManageUsers();
    }

    public function canManagePartyResults(): bool
    {
        return $this->enum !== null && $this->enum->canManagePartyResults();
    }

    public function landingPath(): string
    {
        return $this->enum?->landingPath() ?? '/admin/dashboard';
    }

    public function defaultPermissions(): array
    {
        return $this->enum?->defaultPermissions() ?? [];
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
