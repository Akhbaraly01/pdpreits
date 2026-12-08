<?php

namespace App\Models;

use App\Enums\CredentialChannel;
use App\Enums\EnrollmentStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Support\HierarchyScope;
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
    'name', 'email', 'password', 'role', 'status', 'phone', 'party_id',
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
            'role' => UserRole::class,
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
        return $this->role === UserRole::Admin || $this->role === UserRole::SuperAdmin;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function hasRole(string|UserRole $role): bool
    {
        $value = $role instanceof UserRole ? $role->value : $role;

        return $this->role?->value === $value;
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

        // Direct permission check (user override + role defaults).
        if ($this->checkDirectPermission($value)) {
            return true;
        }

        // Two-segment alias expansion: `module.action` -> `module.*.action`.
        $segments = explode('.', $value, 2);
        if (count($segments) === 2 && ! str_contains($value, '.*.')) {
            [$module, $action] = $segments;
            $alias = $module.'.'.$action;

            foreach (Permission::alias($alias) as $candidate) {
                if ($this->checkDirectPermission($candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check a single permission against user overrides and role defaults.
     */
    private function checkDirectPermission(string $permission): bool
    {
        $userOverride = $this->permissions()->where('permission', $permission)->first();
        if ($userOverride !== null) {
            return $userOverride->granted;
        }

        $roleDefaults = $this->role?->defaultPermissions() ?? [];

        return in_array($permission, $roleDefaults, true) || in_array('*', $roleDefaults, true);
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
        return $this->role instanceof UserRole && $this->role->canVerify();
    }

    public function canAccessSituationRoom(): bool
    {
        return $this->isActive()
            && $this->role instanceof UserRole
            && $this->role->canAccessSituationRoom();
    }

    public function canManageUsers(): bool
    {
        return $this->role instanceof UserRole && $this->role->canManageUsers();
    }

    public function canManagePartyResults(): bool
    {
        return $this->role instanceof UserRole && $this->role->canManagePartyResults();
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
