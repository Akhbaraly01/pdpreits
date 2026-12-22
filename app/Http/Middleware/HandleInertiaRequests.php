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
                'current' => $resolver->landingPathForUser($user),
                'landing' => $resolver->landingPathForUser($user),
                'adminHrefs' => $resolver->adminHrefs($user),
                'is_national' => $resolver->isNational($user),
            ];
        }

        $notifications = $user !== null ? $this->notificationsFor($user) : [];

        $brand = config('transparency.brand');

        return [
            ...parent::share($request),
            'workspace' => $workspace,
            'appName' => $brand['name'] ?? config('app.name'),
            'brand' => [
                'name' => $brand['name'] ?? config('app.name'),
                'short_name' => $brand['short_name'] ?? 'APM REITS',
                'acronym' => $brand['acronym'] ?? 'APM REITS',
                'party' => $brand['party'] ?? 'Allied Peoples Movement',
                'party_acronym' => $brand['party_acronym'] ?? 'APM',
                'tagline' => $brand['tagline'] ?? '',
                'logo' => $brand['logo'] ?? '/apm-reits.svg',
            ],
            'demoMode' => (bool) config('transparency.demo_mode', false),
            'supportEmail' => \App\Models\Setting::get('support_email', config('transparency.support_email')),
            'auth' => [
                'user' => $user === null ? null : $this->userPayload($user, $permissions),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'notifications' => $notifications,
        ];
    }

    /**
     * Real, permission-gated work-queue alerts for the notification bell.
     *
     * @return array<int, array<string, mixed>>
     */
    private function notificationsFor(\App\Models\User $user): array
    {
        $items = [];

        if ($user->hasPermission(Permission::SubmissionsView)) {
            $submissions = \App\Support\AgentScope::scopeSubmissions(\App\Models\ResultSubmission::query(), $user)
                ->with(['pollingUnit:id,code,name', 'election:id,name'])
                ->whereIn('status', ['pending', 'under_review'])
                ->latest('reported_at')
                ->limit(4)
                ->get();

            foreach ($submissions as $submission) {
                $items[] = [
                    'id' => 'submission-'.$submission->id,
                    'title' => $submission->status->value === 'pending'
                        ? 'New submission pending review'
                        : 'Submission under review',
                    'description' => trim(($submission->pollingUnit?->code ?? 'Polling unit').' · '.($submission->election?->name ?? '')),
                    'time' => $submission->reported_at?->toIso8601String() ?? $submission->created_at?->toIso8601String(),
                    'href' => '/admin/submissions',
                    'type' => $submission->status->value === 'pending' ? 'warning' : 'info',
                ];
            }
        }

        if ($user->hasPermission(Permission::DiscrepanciesView)) {
            $reportsQuery = \App\Models\DiscrepancyReport::query()
                ->with(['pollingUnit:id,code,name'])
                ->whereIn('status', ['pending', 'under_review']);

            // The bell only ever shows discrepancies inside the user's own
            // placement (national roles see everything), matching the
            // submissions queue scoping above.
            if (! \App\Support\AgentScope::isNational($user)) {
                $reportsQuery->whereHas('pollingUnit', function ($q) use ($user) {
                    match (\App\Support\AgentScope::levelFor($user)) {
                        'polling_unit' => $q->whereKey($user->polling_unit_id),
                        'ward' => $q->where('ward_id', $user->ward_id),
                        'lga' => $q->whereHas('ward', fn ($w) => $w->where('lga_id', $user->lga_id)),
                        'state' => $q->whereHas('ward.lga', fn ($l) => $l->where('state_id', $user->state_id)),
                        default => $q->whereRaw('1 = 0'),
                    };
                });
            }

            $reports = $reportsQuery
                ->latest()
                ->limit(2)
                ->get();

            foreach ($reports as $report) {
                $items[] = [
                    'id' => 'discrepancy-'.$report->id,
                    'title' => 'Open discrepancy',
                    'description' => trim($report->reference.' · '.($report->pollingUnit?->code ?? 'Polling unit')),
                    'time' => $report->created_at?->toIso8601String(),
                    'href' => '/discrepancies',
                    'type' => 'warning',
                ];
            }
        }

        return collect($items)
            ->sortByDesc('time')
            ->take(6)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(\App\Models\User $user, array $permissions = []): array
    {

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
            'role_expires_at' => $user->role_expires_at?->toIso8601String(),
            'role_expired' => $user->roleHasExpired(),
            'status' => $user->status?->value,
            'enrollment_status' => $user->enrollment_status?->value,
            'is_super_admin' => $user->isSuperAdmin(),
            'can_access_situation_room' => $user->canAccessSituationRoom(),
            'can_verify' => $user->canVerify(),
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
