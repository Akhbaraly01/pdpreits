<?php

namespace App\Models;

use App\Casts\RoleCast;
use App\Enums\CredentialChannel;
use App\Enums\EnrollmentStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Support\HierarchyScope;
use App\Support\RoleValue;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'email', 'password', 'role', 'role_expires_at', 'status', 'phone', 'party_id',
    'state_id', 'lga_id', 'ward_id', 'polling_unit_id', 'supervisor_id',
    'first_name', 'middle_name', 'surname', 'gender', 'date_of_birth',
    'alternate_phone', 'whatsapp_phone', 'nin', 'pvc_number', 'staff_id', 'designation',
    'address_line', 'city', 'address_state', 'postal_code',
    'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship',
    'enrollment_status', 'credential_channel', 'avatar_path',
    'enrolled_by', 'enrolled_at', 'invited_at', 'notes', 'last_login_at',
])]
#[Hidden(['password', 'remember_token', 'nin', 'pvc_number'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => RoleCast::class,
            'role_expires_at' => 'datetime',
            'status' => UserStatus::class,
            'enrollment_status' => EnrollmentStatus::class,
            'credential_channel' => CredentialChannel::class,
            'date_of_birth' => 'date',
            'enrolled_at' => 'datetime',
            'invited_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Relations                                                          */
    /* ------------------------------------------------------------------ */

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function lga(): BelongsTo
    {
        return $this->belongsTo(Lga::class);
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function pollingUnit(): BelongsTo
    {
        return $this->belongsTo(PollingUnit::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(User::class, 'supervisor_id');
    }

    public function enroller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ResultSubmission::class, 'submitted_by');
    }

    public function evidenceUploads(): HasMany
    {
        return $this->hasMany(EvidenceFile::class, 'uploaded_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AgentAssignment::class);
    }

    public function volunteerApplication(): HasOne
    {
        return $this->hasOne(VolunteerApplication::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    /* ------------------------------------------------------------------ */
    /* Role helpers                                                       */
    /* ------------------------------------------------------------------ */

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isAdmin(): bool
    {
        return $this->roleValue()?->isAdmin() ?? false;
    }

    public function isSuperAdmin(): bool
    {
        return $this->roleValue()?->isSuperAdmin() ?? false;
    }

    public function hasRole(string|UserRole|RoleValue $role): bool
    {
        $value = RoleValue::from($role)?->value;

        return $value !== null && $this->roleValue()?->value === $value;
    }

    /**
     * Whether the assigned role grant has lapsed. The stored role is kept
     * for display and audit until a super admin changes or re-grants it.
     */
    public function roleHasExpired(): bool
    {
        return $this->role_expires_at !== null && ! $this->role_expires_at->isFuture();
    }

    /**
     * The role that currently grants access, or null after role expiry.
     */
    public function activeRole(): ?RoleValue
    {
        return $this->roleValue();
    }

    private function roleValue(): ?RoleValue
    {
        if ($this->roleHasExpired()) {
            return null;
        }

        $role = $this->role;

        return $role instanceof RoleValue ? $role : RoleValue::from($role);
    }

    /** @var array<string, UserPermission>|null */
    private ?array $permissionOverrides = null;

    /** @var array<string, RolePermission>|null */
    private ?array $rolePermissionRows = null;

    public function forgetPermissionCache(): void
    {
        $this->permissionOverrides = null;
        $this->rolePermissionRows = null;
    }

    public function setAttribute($key, $value)
    {
        if ($key === 'role' || $key === 'role_expires_at') {
            $this->forgetPermissionCache();
        }

        return parent::setAttribute($key, $value);
    }

    public function refresh()
    {
        $this->forgetPermissionCache();

        return parent::refresh();
    }

    /* ------------------------------------------------------------------ */
    /* Permissions                                                        */
    /* ------------------------------------------------------------------ */

    /**
     * Effective permission check. Super admin passes everything ('*').
     * Per-user overrides win over role defaults.
     * Two-segment aliases (e.g. `users.view`) expand to every
     * `users.*.view` catalog entry and grant when any is held (spec S64).
     */
    public function hasPermission(string|Permission $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $value = $permission instanceof Permission ? $permission->value : $permission;

        $decision = $this->exactPermissionDecision($value);
        if ($decision !== null) {
            return $decision;
        }

        $segments = explode('.', $value);

        if (count($segments) === 3) {
            // `module.resource.action` falls back to its two-segment alias
            // (`module.action`), matching defaults like `users.manage`.
            [$module, , $action] = $segments;

            return $this->exactPermissionDecision($module.'.'.$action) ?? false;
        }

        if (count($segments) === 2 && ! str_contains($value, '.*.')) {
            foreach (Permission::alias($value) as $candidate) {
                if ($this->exactPermissionDecision($candidate) === true) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Decision for one exact permission value: per-user override wins over
     * the role's DB row, which wins over the built-in default set. Null
     * means "not decided at this level".
     */
    private function exactPermissionDecision(string $permission): ?bool
    {
        $override = $this->userPermissionRows()[$permission] ?? null;
        if ($override !== null) {
            return (bool) $override->granted;
        }

        $roleRow = $this->rolePermissionRows()[$permission] ?? null;
        if ($roleRow !== null) {
            return (bool) $roleRow->granted;
        }

        $defaults = $this->roleValue()?->defaultPermissions() ?? [];

        if (in_array('*', $defaults, true)) {
            return true;
        }

        return in_array($permission, $defaults, true) ? true : null;
    }

    /** @return array<string, UserPermission> */
    private function userPermissionRows(): array
    {
        if ($this->permissionOverrides === null) {
            $this->permissionOverrides = $this->permissions()->get()->keyBy('permission')->all();
        }

        return array_filter(
            $this->permissionOverrides,
            fn (UserPermission $row) => $row->expires_at === null || $row->expires_at->isFuture(),
        );
    }

    /** @return array<string, RolePermission> */
    private function rolePermissionRows(): array
    {
        if ($this->roleHasExpired()) {
            return [];
        }

        if ($this->rolePermissionRows === null) {
            $this->rolePermissionRows = RolePermission::query()
                ->where('role', $this->roleValue()?->value)
                ->get()
                ->keyBy('permission')
                ->all();
        }

        return $this->rolePermissionRows;
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function canVerify(): bool
    {
        return $this->hasPermission(Permission::SubmissionsVerify);
    }

    public function canAccessSituationRoom(): bool
    {
        return $this->isActive() && $this->hasPermission(Permission::SituationRoomAccess);
    }

    public function canManageUsers(): bool
    {
        return $this->hasPermission(Permission::UsersManage);
    }

    public function canManagePartyResults(): bool
    {
        return $this->hasRole(UserRole::PartyAdmin)
            || $this->hasPermission(Permission::PartiesManage);
    }

    /* ------------------------------------------------------------------ */
    /* Hierarchy                                                          */
    /* ------------------------------------------------------------------ */

    public function hierarchy(): HierarchyScope
    {
        return new HierarchyScope($this);
    }

    /**
     * The geographic scope label, e.g. "Kano State" or "National".
     */
    public function scopeLabel(): string
    {
        return $this->hierarchy()->label();
    }

    /**
     * Full name assembled from enrollment parts when available.
     */
    public function fullName(): string
    {
        $parts = array_filter([$this->first_name, $this->middle_name, $this->surname]);

        return $parts === [] ? $this->name : implode(' ', $parts);
    }

    /**
     * Display initials for avatars.
     */
    public function initials(): string
    {
        return collect(explode(' ', $this->fullName()))
            ->filter()
            ->map(fn ($part) => mb_substr($part, 0, 1))
            ->take(2)
            ->implode('');
    }
}
