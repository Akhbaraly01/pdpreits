<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $permissions = [];
        if ($user !== null) {
            foreach (Permission::values() as $permission) {
                if ($user->hasPermission($permission)) {
                    $permissions[] = $permission;
                }
            }
        }

        $workspace = null;
        if ($user !== null) {
            $resolver = app(\App\Support\WorkspaceResolver::class);
            $workspace = [
                'current' => $resolver->landingPath($user->role),
                'landing' => $resolver->landingPath($user->role),
                'adminHrefs' => $resolver->adminHrefs($user),
                'is_national' => $resolver->isNational($user),
            ];
        }

        $brand = config('transparency.brand');

        return [
            ...parent::share($request),
            'workspace' => $workspace,
            'appName' => $brand['name'] ?? config('app.name'),
            'brand' => [
                'name' => $brand['name'] ?? config('app.name'),
                'short_name' => $brand['short_name'] ?? 'PRPIEIS',
                'acronym' => $brand['acronym'] ?? 'PRPIEIS',
                'party' => $brand['party'] ?? 'Peoples Redemption Party',
                'party_acronym' => $brand['party_acronym'] ?? 'PRP',
                'tagline' => $brand['tagline'] ?? '',
                'logo' => $brand['logo'] ?? '/prp-logo.svg',
            ],
            'demoMode' => (bool) config('transparency.demo_mode', false),
            'supportEmail' => config('transparency.support_email'),
            'auth' => [
                'user' => $user === null ? null : $this->userPayload($user),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(\App\Models\User $user): array
    {
        $permissions = [];
        foreach (Permission::values() as $permission) {
            if ($user->hasPermission($permission)) {
                $permissions[] = $permission;
            }
        }

        $hierarchy = $user->hierarchy();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'full_name' => $user->fullName(),
            'initials' => $user->initials(),
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role?->value,
            'role_label' => $user->role?->label(),
            'status' => $user->status?->value,
            'enrollment_status' => $user->enrollment_status?->value,
            'is_super_admin' => $user->isSuperAdmin(),
            'can_access_situation_room' => $user->canAccessSituationRoom(),
            'can_verify' => $user->role?->canVerify() ?? false,
            'can_manage_users' => $user->canManageUsers(),
            'can_manage_party_results' => $user->canManagePartyResults(),
            'permissions' => $permissions,
            'scope' => [
                'level' => $hierarchy->level(),
                'label' => $hierarchy->label(),
                'is_national' => $hierarchy->isNational(),
                'state' => $user->state?->only(['id', 'name']),
                'lga' => $user->lga?->only(['id', 'name']),
                'ward' => $user->ward?->only(['id', 'name']),
                'polling_unit' => $user->pollingUnit?->only(['id', 'name']),
            ],
        ];
    }
}
