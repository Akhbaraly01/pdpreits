<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DiscrepancyStatus;
use App\Enums\SubmissionStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\AgentAssignment;
use App\Models\AuditLog;
use App\Models\CandidatePhoto;
use App\Models\CollationForm;
use App\Models\DiscrepancyReport;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use App\Support\AgentScope;
use App\Support\AuditLogger;
use App\Support\HierarchyScope;
use App\Support\RoleAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $user = $request->user();
        $scope = new HierarchyScope($user);

        $stats = [
            'total_users' => User::count(),
            'total_agents' => User::whereIn('role', [UserRole::Agent->value, UserRole::SuperAgent->value])->count(),
            'active_users' => User::where('status', UserStatus::Active->value)->count(),
            'suspended_users' => User::where('status', UserStatus::Suspended->value)->count(),
            'total_elections' => Election::count(),
            'active_elections' => Election::whereIn('status', [\App\Enums\ElectionStatus::Live->value, \App\Enums\ElectionStatus::Collation->value])->count(),
            'upcoming_elections' => Election::where('status', 'upcoming')->count(),
            'archived_elections' => Election::where('status', 'archived')->count(),
            'total_submissions' => ResultSubmission::count(),
            'pending_submissions' => ResultSubmission::where('status', SubmissionStatus::Pending->value)->count(),
            'verified_submissions' => ResultSubmission::where('status', SubmissionStatus::Verified->value)->count(),
            'rejected_submissions' => ResultSubmission::where('status', SubmissionStatus::Rejected->value)->count(),
            'total_parties' => Party::where('is_active', true)->count(),
            'total_candidates' => ElectionCandidate::count(),
            'total_audit_logs' => AuditLog::count(),
            'total_states' => State::count(),
            'total_lgas' => Lga::count(),
            'total_wards' => Ward::count(),
            'total_polling_units' => PollingUnit::count(),
            'registered_voters' => (int) PollingUnit::query()->sum('registered_voters'),
        ];

        $scopedSubmissions = function () use ($scope, $user) {
            $query = ResultSubmission::query();

            if (! $scope->isNational()) {
                $query = $query->whereHas('pollingUnit.ward.lga', function ($q) use ($user): void {
                    if ($user->state_id !== null) {
                        $q->where('state_id', $user->state_id);
                    }
                    if ($user->lga_id !== null) {
                        $q->where('id', $user->lga_id);
                    }
                })->when($user->ward_id !== null, fn ($q) => $q->whereHas('pollingUnit', fn ($pu) => $pu->where('ward_id', $user->ward_id)))
                    ->when($user->polling_unit_id !== null, fn ($q) => $q->where('polling_unit_id', $user->polling_unit_id));
            }

            return app(\App\Support\ScopeResolver::class)->applyToQuery($query, $user, \App\Enums\Permission::SubmissionsView->value, [
                'state' => 'pollingUnit.ward.lga.state_id',
                'lga' => 'pollingUnit.ward.lga_id',
                'ward' => 'pollingUnit.ward_id',
                'polling_unit' => 'polling_unit_id',
                'own' => 'submitted_by',
            ]);
        };

        $attention = [
            'pending_submissions' => $scopedSubmissions()->where('status', SubmissionStatus::Pending->value)->count(),
            'under_review_submissions' => $scopedSubmissions()->where('status', SubmissionStatus::UnderReview->value)->count(),
            'open_discrepancies' => DiscrepancyReport::query()
                ->whereIn('status', [DiscrepancyStatus::Pending->value, DiscrepancyStatus::UnderReview->value])
                ->count(),
            'flagged_results' => PollingUnitResult::query()->where('verification_status', 'flagged')->count(),
            'suspended_users' => $stats['suspended_users'],
            'expired_role_grants' => User::query()->whereNotNull('role_expires_at')->where('role_expires_at', '<=', now())->count(),
            'expiring_role_grants_7d' => User::query()->whereNotNull('role_expires_at')
                ->where('role_expires_at', '>', now())
                ->where('role_expires_at', '<=', now()->addDays(7))
                ->count(),
        ];

        $demoMode = (bool) config('transparency.demo_mode', false);
        $reportingUnits = PollingUnitResult::query()
            ->when(! $demoMode, fn ($q) => $q->where('is_demo', false))
            ->where('verification_status', '!=', 'rejected')
            ->distinct()
            ->count('polling_unit_id');
        $totalUnits = (int) $stats['total_polling_units'];

        $coverage = [
            'total_units' => $totalUnits,
            'reporting_units' => $reportingUnits,
            'coverage_percent' => $totalUnits > 0 ? round($reportingUnits / $totalUnits * 100, 1) : 0,
            'registered_voters' => $stats['registered_voters'],
        ];

        $recentSubmissions = $scopedSubmissions()
            ->with(['election:id,name,slug', 'pollingUnit:id,code,name'])
            ->latest('reported_at')
            ->limit(8)
            ->get()
            ->map(fn (ResultSubmission $s) => [
                'id' => $s->id,
                'reference' => $s->reference,
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
                'is_demo' => (bool) $s->is_demo,
                'reported_at' => $s->reported_at?->toIso8601String(),
                'election' => $s->election?->only(['id', 'name', 'slug']),
                'polling_unit' => $s->pollingUnit?->only(['id', 'code', 'name']),
            ])
            ->all();

        $recentAuditLogs = AuditLog::query()
            ->with('user:id,name,email')
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->user?->only(['id', 'name', 'email']),
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();

        $expiringGrants = User::query()
            ->whereNotNull('role_expires_at')
            ->orderBy('role_expires_at')
            ->limit(8)
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role_label' => $u->role?->label(),
                'role_expires_at' => $u->role_expires_at?->toIso8601String(),
                'expired' => $u->roleHasExpired(),
            ])
            ->all();

        $adminAccess = [];

        if ($user->isSuperAdmin()) {
            $adminRoleValues = collect(UserRole::consoleRoles())
                ->map(fn (UserRole $role) => $role->value)
                ->merge(Role::query()->pluck('slug'))
                ->unique()
                ->values()
                ->all();

            $adminAccess = User::query()
                ->whereIn('role', $adminRoleValues)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'status'])
                ->map(fn (User $adminUser) => [
                    'id' => $adminUser->id,
                    'name' => $adminUser->name,
                    'email' => $adminUser->email,
                    'role' => $adminUser->role?->value,
                    'role_label' => $adminUser->role?->label(),
                    'status' => $adminUser->status->value,
                    'status_label' => $adminUser->status->label(),
                    'suspended' => $adminUser->status === UserStatus::Suspended,
                    'enabled' => $adminUser->status === UserStatus::Active,
                    'is_self' => $adminUser->id === $user->id,
                ])
                ->all();
        }

        return Inertia::render('admin/dashboard', [
            'stats' => $stats,
            'attention' => $attention,
            'coverage' => $coverage,
            'recentSubmissions' => $recentSubmissions,
            'recentAuditLogs' => $recentAuditLogs,
            'expiringGrants' => $expiringGrants,
            'adminAccess' => $adminAccess,
        ]);
    }

    public function users(Request $request): Response
    {
        $query = User::query()->with(['party', 'state', 'lga', 'ward', 'pollingUnit']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $users = $query->orderBy('created_at', 'desc')->paginate(15)->through(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role->value,
            'role_label' => $u->role->label(),
            'role_expires_at' => $u->role_expires_at?->toIso8601String(),
            'role_expired' => $u->roleHasExpired(),
            'status' => $u->status->value,
            'status_label' => $u->status->label(),
            'party' => $u->party?->only(['id', 'name', 'acronym']),
            'party_id' => $u->party_id,
            'phone' => $u->phone,
            'state_id' => $u->state_id,
            'lga_id' => $u->lga_id,
            'ward_id' => $u->ward_id,
            'polling_unit_id' => $u->polling_unit_id,
            'scope_label' => $u->scopeLabel(),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'created_at' => $u->created_at->toIso8601String(),
        ]);

        $roleOptions = collect(UserRole::cases())->map(fn ($r) => [
            'value' => $r->value,
            'label' => $r->label(),
        ])->values()->all();

        $customRoleOptions = Role::query()->orderBy('name')->get(['slug', 'name'])
            ->map(fn (Role $role) => ['value' => $role->slug, 'label' => $role->name])
            ->all();

        return Inertia::render('admin/users', [
            'users' => $users,
            'roles' => array_merge($roleOptions, $customRoleOptions),
            'parties' => Party::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'acronym'])
                ->map(fn (Party $p) => ['id' => $p->id, 'name' => $p->name, 'acronym' => $p->acronym])
                ->all(),
            'statuses' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'suspended', 'label' => 'Suspended'],
            ],
            'states' => State::query()->orderBy('name')->get(['id', 'name', 'code'])->all(),
            'lgas' => Lga::query()->orderBy('name')->get(['id', 'name', 'code', 'state_id'])->all(),
            'filters' => [
                'search' => $request->input('search', ''),
                'role' => $request->input('role', ''),
                'status' => $request->input('status', ''),
            ],
        ]);
    }

    public function storeUser(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'role' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]{2,39}$/'],
            'status' => ['required', Rule::in(array_column(UserStatus::cases(), 'value'))],
            'party_id' => ['nullable', 'exists:parties,id'],
            'phone' => ['nullable', 'string', 'max:32'],
            'state_id' => ['nullable', 'exists:states,id'],
            'lga_id' => ['nullable', 'exists:lgas,id'],
            'ward_id' => ['nullable', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'exists:polling_units,id'],
        ]);

        abort_if(
            ! $this->roleExists($request->input('role')),
            422,
            'The selected role does not exist.',
        );

        abort_if(
            $request->input('role') === UserRole::SuperAdmin->value && ! $request->user()->isSuperAdmin(),
            403,
            'Only a super admin can create a super admin account.',
        );

        $placement = $this->placementFromRequest($request);
        $this->assertPlacementConsistent($placement, $request->input('role'));

        $user = User::create([
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'password' => Hash::make($request->input('password')),
            'role' => $request->input('role'),
            'status' => $request->input('status'),
            'party_id' => $request->input('party_id'),
            'phone' => $request->input('phone'),
            ...$placement,
        ]);

        AuditLogger::record(
            'admin.user_created',
            $user,
            null,
            ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value, ...$placement],
            $request->user()->id,
        );

        return back()->with('success', "User {$user->name} created successfully.");
    }

    public function updateUser(Request $request, User $user)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['nullable', 'string', 'min:8', 'max:255', 'confirmed'],
            'role' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]{2,39}$/'],
            'status' => ['required', Rule::in(array_column(UserStatus::cases(), 'value'))],
            'party_id' => ['nullable', 'exists:parties,id'],
            'phone' => ['nullable', 'string', 'max:32'],
            'state_id' => ['nullable', 'exists:states,id'],
            'lga_id' => ['nullable', 'exists:lgas,id'],
            'ward_id' => ['nullable', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'exists:polling_units,id'],
        ]);

        abort_if(
            ! $this->roleExists($request->input('role')),
            422,
            'The selected role does not exist.',
        );

        if ($user->id === $request->user()->id && $request->input('status') === UserStatus::Suspended->value) {
            return back()->with('error', 'You cannot suspend your own account.');
        }

        $placement = $this->placementFromRequest($request, $user);
        $this->assertPlacementConsistent($placement, $request->input('role'));

        $oldValues = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'status' => $user->status->value,
            'party_id' => $user->party_id,
            'state_id' => $user->state_id,
            'lga_id' => $user->lga_id,
            'ward_id' => $user->ward_id,
            'polling_unit_id' => $user->polling_unit_id,
        ];

        $attributes = [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'status' => $request->input('status'),
            'party_id' => $request->input('party_id'),
            'phone' => $request->input('phone'),
            ...$placement,
        ];

        $passwordReset = $request->filled('password');
        if ($passwordReset) {
            $attributes['password'] = Hash::make($request->input('password'));
        }

        $user->update($attributes);

        // Role changes go through the single guarded write path (self-assign,
        // super-admin grants, last-super-admin and audit rules all enforced).
        if ($request->input('role') !== $oldValues['role']) {
            app(RoleAssignmentService::class)->assign(
                $request->user(),
                $user,
                $request->input('role'),
            );
        }

        AuditLogger::record(
            'admin.user_updated',
            $user->fresh(),
            $oldValues,
            [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'status' => $user->status->value,
                'password_reset' => $passwordReset,
                ...$placement,
            ],
            $request->user()->id,
        );

        return back()->with('success', "User {$user->name} updated successfully.".($passwordReset ? ' Password reset applied.' : ''));
    }

    public function destroyUser(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $isActiveSuperAdmin = $user->role?->value === UserRole::SuperAdmin->value
            && $user->status === UserStatus::Active
            && ! $user->roleHasExpired();

        if ($isActiveSuperAdmin) {
            $anotherSuperAdmin = User::query()
                ->where('role', UserRole::SuperAdmin->value)
                ->where('id', '!=', $user->id)
                ->where('status', UserStatus::Active->value)
                ->where(fn ($q) => $q->whereNull('role_expires_at')->orWhere('role_expires_at', '>', now()))
                ->exists();

            if (! $anotherSuperAdmin) {
                return back()->with('error', 'At least one active super admin is required.');
            }
        }

        $hasActivity = $user->submissions()->exists()
            || $user->evidenceUploads()->exists()
            || ResultSubmission::query()->where('reviewer_id', $user->id)->exists();

        if ($hasActivity) {
            return back()->with('error', 'This user has election activity and cannot be deleted. Suspend the account instead to preserve the audit trail.');
        }

        $userName = $user->name;
        $user->delete();

        AuditLogger::record(
            'admin.user_deleted',
            null,
            ['name' => $userName, 'id' => $user->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "User {$userName} deleted successfully.");
    }

    public function parties(Request $request): Response
    {
        $query = Party::query()->orderBy('name');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('acronym', 'like', "%{$search}%");
            });
        }

        $parties = $query->paginate(15)->through(fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'acronym' => $p->acronym,
            'color' => $p->color,
            'logo_path' => $p->logo_path,
            'founded_year' => $p->founded_year,
            'ideology' => $p->ideology,
            'is_active' => $p->is_active,
            'candidate_count' => $p->candidates()->count(),
            'user_count' => $p->users()->count(),
        ]);

        return Inertia::render('admin/parties', [
            'parties' => $parties,
            'filters' => [
                'search' => $request->input('search', ''),
            ],
        ]);
    }

    public function storeParty(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:parties'],
            'acronym' => ['required', 'string', 'max:16', 'unique:parties'],
            'color' => ['nullable', 'string', 'max:9'],
            'founded_year' => ['nullable', 'integer', 'min:1900', 'max:2027'],
            'ideology' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $party = Party::create([
            'name' => $request->input('name'),
            'acronym' => $request->input('acronym'),
            'color' => $request->input('color', '#6b7280'),
            'founded_year' => $request->input('founded_year'),
            'ideology' => $request->input('ideology'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLogger::record(
            'admin.party_created',
            $party,
            null,
            ['name' => $party->name, 'acronym' => $party->acronym],
            $request->user()->id,
        );

        return back()->with('success', "Party {$party->name} created successfully.");
    }

    public function elections(Request $request): Response
    {
        $query = Election::query()->withCount('candidates');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $elections = $query->orderByDesc('election_date')->paginate(15)->through(fn ($e) => [
            'id' => $e->id,
            'name' => $e->name,
            'slug' => $e->slug,
            'type' => $e->type->value,
            'type_label' => $e->type->label(),
            'status' => $e->status->value,
            'status_label' => $e->status->label(),
            'election_date' => $e->election_date?->toDateString(),
            'candidate_count' => $e->candidates_count,
            'is_demo' => $e->is_demo,
            'registered_voters' => $e->registered_voters,
            'total_units' => $e->total_units,
            'reporting_units' => $e->reporting_units,
        ]);

        return Inertia::render('admin/elections', [
            'elections' => $elections,
            'types' => [
                ['value' => 'presidential', 'label' => 'Presidential'],
                ['value' => 'governorship', 'label' => 'Governorship'],
                ['value' => 'senatorial', 'label' => 'Senatorial'],
                ['value' => 'house_of_representatives', 'label' => 'House of Representatives'],
                ['value' => 'state_assembly', 'label' => 'State House of Assembly'],
                ['value' => 'local_government', 'label' => 'Local Government'],
            ],
            'statuses' => [
                ['value' => 'upcoming', 'label' => 'Upcoming'],
                ['value' => 'live', 'label' => 'Live'],
                ['value' => 'collation', 'label' => 'Collation'],
                ['value' => 'declared', 'label' => 'Declared'],
                ['value' => 'archived', 'label' => 'Archived'],
            ],
            'filters' => [
                'search' => $request->input('search', ''),
                'type' => $request->input('type', ''),
                'status' => $request->input('status', ''),
            ],
        ]);
    }

    public function updateParty(Request $request, Party $party)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:parties,name,'.$party->id],
            'acronym' => ['required', 'string', 'max:16', 'unique:parties,acronym,'.$party->id],
            'color' => ['nullable', 'string', 'max:9'],
            'founded_year' => ['nullable', 'integer', 'min:1900', 'max:2027'],
            'ideology' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $oldValues = [
            'name' => $party->name,
            'acronym' => $party->acronym,
            'color' => $party->color,
            'founded_year' => $party->founded_year,
            'ideology' => $party->ideology,
            'is_active' => $party->is_active,
        ];

        $party->update([
            'name' => $request->input('name'),
            'acronym' => $request->input('acronym'),
            'color' => $request->input('color'),
            'founded_year' => $request->input('founded_year'),
            'ideology' => $request->input('ideology'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLogger::record(
            'admin.party_updated',
            $party,
            $oldValues,
            ['name' => $party->name, 'acronym' => $party->acronym],
            $request->user()->id,
        );

        return back()->with('success', "Party {$party->name} updated successfully.");
    }

    public function destroyParty(Request $request, Party $party)
    {
        if ($party->candidates()->exists() || $party->users()->exists()) {
            return back()->with('error', 'This party still has candidates or officials and cannot be deleted. Deactivate it instead to preserve the record.');
        }

        $partyName = $party->name;
        $party->delete();

        AuditLogger::record(
            'admin.party_deleted',
            null,
            ['name' => $partyName, 'id' => $party->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "Party {$partyName} deleted successfully.");
    }

    public function storeElection(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:120', 'unique:elections'],
            'type' => ['required', Rule::in(array_column(\App\Enums\ElectionType::cases(), 'value'))],
            'election_date' => ['required', 'date'],
            'status' => ['required', Rule::in(array_column(\App\Enums\ElectionStatus::cases(), 'value'))],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_demo' => ['boolean'],
        ]);

        $election = Election::create([
            'name' => $request->input('name'),
            'slug' => $request->input('slug'),
            'type' => $request->input('type'),
            'election_date' => $request->input('election_date'),
            'status' => $request->input('status'),
            'description' => $request->input('description'),
            'is_demo' => $request->boolean('is_demo', false),
        ]);

        AuditLogger::record(
            'admin.election_created',
            $election,
            null,
            ['name' => $election->name, 'slug' => $election->slug, 'type' => $election->type->value],
            $request->user()->id,
        );

        return back()->with('success', "Election {$election->name} created successfully.");
    }

    public function updateElection(Request $request, Election $election)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:120', Rule::unique('elections')->ignore($election->id)],
            'type' => ['required', Rule::in(array_column(\App\Enums\ElectionType::cases(), 'value'))],
            'election_date' => ['required', 'date'],
            'status' => ['required', Rule::in(array_column(\App\Enums\ElectionStatus::cases(), 'value'))],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_demo' => ['boolean'],
        ]);

        $oldValues = [
            'name' => $election->name,
            'slug' => $election->slug,
            'type' => $election->type->value,
            'status' => $election->status->value,
            'description' => $election->description,
            'is_demo' => $election->is_demo,
        ];

        $election->update([
            'name' => $request->input('name'),
            'slug' => $request->input('slug'),
            'type' => $request->input('type'),
            'election_date' => $request->input('election_date'),
            'status' => $request->input('status'),
            'description' => $request->input('description'),
            'is_demo' => $request->boolean('is_demo', false),
        ]);

        AuditLogger::record(
            'admin.election_updated',
            $election,
            $oldValues,
            ['name' => $election->name, 'slug' => $election->slug, 'type' => $election->type->value],
            $request->user()->id,
        );

        return back()->with('success', "Election {$election->name} updated successfully.");
    }

    public function destroyElection(Request $request, Election $election)
    {
        if ($election->candidates()->exists() || $election->submissions()->exists() || PollingUnitResult::query()->where('election_id', $election->id)->exists()) {
            return back()->with('error', 'This election already has candidates or results and cannot be deleted. Archive it instead to preserve the record.');
        }

        $electionName = $election->name;
        $election->delete();

        AuditLogger::record(
            'admin.election_deleted',
            null,
            ['name' => $electionName, 'id' => $election->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "Election {$electionName} deleted successfully.");
    }

    public function auditLogs(Request $request): Response
    {
        $query = AuditLog::query()->with('user');

        if ($request->filled('action')) {
            $query->where('action', 'like', "%{$request->input('action')}%");
        }

        $logs = $query->orderBy('created_at', 'desc')->paginate(20)->through(fn ($l) => [
            'id' => $l->id,
            'action' => $l->action,
            'user' => $l->user?->only(['name', 'email']),
            'auditable_type' => $l->auditable_type,
            'auditable_id' => $l->auditable_id,
            'old_values' => $l->old_values,
            'new_values' => $l->new_values,
            'ip_address' => $l->ip_address,
            'created_at' => $l->created_at->toIso8601String(),
        ]);

        return Inertia::render('admin/audit-logs', [
            'logs' => $logs,
        ]);
    }

    public function submissions(Request $request): Response
    {
        $query = AgentScope::scopeSubmissions(ResultSubmission::query(), $request->user())->with([
            'election',
            'pollingUnit.ward.lga.state',
            'submitter',
            'results.party',
            'evidenceFiles',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('election_id')) {
            $query->where('election_id', $request->input('election_id'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhereHas('pollingUnit', fn ($pu) => $pu->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%"));
            });
        }

        $submissions = $query->orderByDesc('created_at')->paginate(20)->through(fn (ResultSubmission $s) => [
            'id' => $s->id,
            'reference' => $s->reference,
            'status' => $s->status->value,
            'status_label' => $s->status->label(),
            'election' => $s->election?->only(['id', 'name']),
            'polling_unit' => $s->pollingUnit?->only(['id', 'name', 'code']),
            'ward' => $s->pollingUnit?->ward?->only(['id', 'name']),
            'lga' => $s->pollingUnit?->ward?->lga?->only(['id', 'name']),
            'state' => $s->pollingUnit?->ward?->lga?->state?->only(['id', 'name']),
            'submitter' => $s->submitter?->only(['id', 'name']),
            'registered_voters' => $s->registered_voters,
            'accredited_voters' => $s->accredited_voters,
            'total_valid_votes' => $s->total_valid_votes,
            'rejected_votes' => $s->rejected_votes,
            'presiding_officer_name' => $s->presiding_officer_name,
            'evidence_count' => $s->evidenceFiles->count(),
            'results' => $s->results->map(fn ($r) => [
                'party' => $r->party?->acronym,
                'party_name' => $r->party?->name,
                'color' => $r->party?->color,
                'votes' => $r->votes,
            ])->sortByDesc('votes')->values()->all(),
            'created_at' => $s->created_at->toIso8601String(),
        ]);

        return Inertia::render('admin/submissions', [
            'submissions' => $submissions,
            'elections' => Election::query()->orderByDesc('election_date')->get(['id', 'name'])->all(),
            'statuses' => [
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'under_review', 'label' => 'Under review'],
                ['value' => 'verified', 'label' => 'Verified'],
                ['value' => 'rejected', 'label' => 'Rejected'],
            ],
            'filters' => [
                'status' => $request->input('status', ''),
                'search' => $request->input('search', ''),
                'election_id' => $request->input('election_id', ''),
            ],
        ]);
    }

    public function analytics(Request $request): Response
    {
        $scopedSubmissions = fn () => app(\App\Support\ScopeResolver::class)->applyToQuery(
            ResultSubmission::query(),
            $request->user(),
            \App\Enums\Permission::AnalyticsView->value,
            [
                'state' => 'pollingUnit.ward.lga.state_id',
                'lga' => 'pollingUnit.ward.lga_id',
                'ward' => 'pollingUnit.ward_id',
                'polling_unit' => 'polling_unit_id',
                'own' => 'submitted_by',
            ],
        );

        $totalSubmissions = $scopedSubmissions()->count();
        $verifiedSubmissions = $scopedSubmissions()->where('status', SubmissionStatus::Verified->value)->count();

        $trendRows = $scopedSubmissions()
            ->selectRaw('DATE(reported_at) as day, COUNT(*) as total')
            ->where('reported_at', '>=', now()->subDays(13)->startOfDay())
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $trend = collect(range(0, 13))->map(function (int $offset) use ($trendRows) {
            $day = now()->subDays(13 - $offset)->toDateString();

            return ['day' => $day, 'count' => (int) ($trendRows[$day] ?? 0)];
        })->all();

        $byStatus = $scopedSubmissions()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $demoMode = (bool) config('transparency.demo_mode', false);
        $topElections = Election::query()
            ->withCount('candidates')
            ->orderByDesc('election_date')
            ->limit(6)
            ->get()
            ->map(function (Election $election) use ($demoMode) {
                $reportingUnits = PollingUnitResult::query()
                    ->where('election_id', $election->id)
                    ->when(! $demoMode, fn ($q) => $q->where('is_demo', false))
                    ->where('verification_status', '!=', 'rejected')
                    ->distinct()
                    ->count('polling_unit_id');

                return [
                    'id' => $election->id,
                    'name' => $election->name,
                    'slug' => $election->slug,
                    'type_label' => $election->type->label(),
                    'status_label' => $election->status->label(),
                    'election_date' => $election->election_date?->toDateString(),
                    'candidate_count' => $election->candidates_count,
                    'reporting_units' => $reportingUnits,
                    'total_units' => (int) ($election->total_units ?? 0),
                ];
            })
            ->all();

        $coverageByState = DB::table('states')
            ->leftJoin('lgas', 'lgas.state_id', '=', 'states.id')
            ->leftJoin('wards', 'wards.lga_id', '=', 'lgas.id')
            ->leftJoin('polling_units', 'polling_units.ward_id', '=', 'wards.id')
            ->selectRaw('states.code, states.name, COUNT(DISTINCT polling_units.id) as polling_units, COALESCE(SUM(polling_units.registered_voters), 0) as registered_voters')
            ->groupBy('states.id', 'states.code', 'states.name')
            ->orderByDesc('registered_voters')
            ->limit(8)
            ->get()
            ->map(fn ($state) => [
                'code' => $state->code,
                'name' => $state->name,
                'polling_units' => (int) $state->polling_units,
                'registered_voters' => (int) $state->registered_voters,
            ])
            ->all();

        return Inertia::render('admin/analytics', [
            'stats' => [
                'total_users' => User::count(),
                'active_users' => User::where('status', UserStatus::Active->value)->count(),
                'total_submissions' => $totalSubmissions,
                'verified_submissions' => $verifiedSubmissions,
                'pending_submissions' => $scopedSubmissions()->where('status', SubmissionStatus::Pending->value)->count(),
                'under_review_submissions' => $scopedSubmissions()->where('status', SubmissionStatus::UnderReview->value)->count(),
                'rejected_submissions' => $scopedSubmissions()->where('status', SubmissionStatus::Rejected->value)->count(),
                'total_elections' => Election::count(),
                'total_parties' => Party::where('is_active', true)->count(),
                'verification_rate' => $totalSubmissions > 0 ? round($verifiedSubmissions / $totalSubmissions * 100, 1) : 0,
            ],
            'trend' => $trend,
            'byStatus' => collect(SubmissionStatus::cases())->map(fn (SubmissionStatus $status) => [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => (int) ($byStatus[$status->value] ?? 0),
            ])->values()->all(),
            'topElections' => $topElections,
            'coverageByState' => $coverageByState,
        ]);
    }

    public function settings(Request $request): Response
    {
        return Inertia::render('admin/settings', [
            'settings' => [
                [
                    'key' => 'support_email',
                    'value' => \App\Models\Setting::get('support_email', config('transparency.support_email')),
                    'immutable' => false,
                ],
                [
                    'key' => 'demo_mode',
                    'value' => (bool) config('transparency.demo_mode', false),
                    'immutable' => true,
                ],
            ],
        ]);
    }

    public function updateSettings(Request $request)
    {
        abort_if(
            $request->user() === null || ! $request->user()->hasPermission('settings.settings.manage'),
            403,
            'You do not have permission to manage settings.',
        );

        $validated = $request->validate([
            'key' => ['required', 'string', Rule::in(['support_email'])],
            'value' => ['required', 'string', 'email', 'max:255'],
        ]);

        $oldValue = \App\Models\Setting::get($validated['key'], config('transparency.support_email'));
        \App\Models\Setting::set($validated['key'], trim($validated['value']));

        AuditLogger::record(
            'admin.setting_updated',
            null,
            [$validated['key'] => $oldValue],
            [$validated['key'] => trim($validated['value'])],
            $request->user()->id,
        );

        return back()->with('success', 'Setting saved and applied immediately.');
    }

    public function states(Request $request): Response
    {
        $user = $request->user();

        $statesQuery = \App\Models\State::query();

        if (! AgentScope::isNational($user) && $user->state_id !== null) {
            $statesQuery->whereKey($user->state_id);
        } elseif (! AgentScope::isNational($user) && AgentScope::levelFor($user) === null && AgentScope::isAgentRole($user)) {
            $statesQuery->whereRaw('1 = 0');
        }

        return Inertia::render('admin/states', [
            'states' => $statesQuery
                ->withCount(['lgas', 'wards'])
                ->withSum('wards', 'registered_voters')
                ->addSelect([
                    'polling_units_count' => \App\Models\PollingUnit::query()
                        ->selectRaw('count(*)')
                        ->join('wards', 'wards.id', '=', 'polling_units.ward_id')
                        ->join('lgas', 'lgas.id', '=', 'wards.lga_id')
                        ->whereColumn('lgas.state_id', 'states.id'),
                ])
                ->orderBy('name')
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'code' => $s->code,
                    'lgas_count' => $s->lgas_count,
                    'wards_count' => $s->wards_count,
                    'polling_units_count' => (int) ($s->polling_units_count ?? 0),
                    'registered_voters' => (int) ($s->wards_sum_registered_voters ?? 0),
                ]),
        ]);
    }

    public function lgas(Request $request): Response
    {
        $user = $request->user();
        $this->abortIfStateFilterOutOfScope($user, $request->input('state_id'));
        $this->abortIfLgaFilterOutOfScope($user, $request->input('lga_id'));

        $query = \App\Models\Lga::query()
            ->with('state')
            ->withCount(['wards', 'pollingUnits'])
            ->orderBy('name');

        if ($request->filled('state_id')) {
            $query->where('state_id', $request->input('state_id'));
        }

        if (! AgentScope::isNational($user)) {
            if ($user->lga_id !== null) {
                $query->whereKey($user->lga_id);
            } elseif ($user->state_id !== null) {
                $query->where('state_id', $user->state_id);
            } elseif (AgentScope::isAgentRole($user)) {
                $query->whereRaw('1 = 0');
            }
        }

        $stateOptions = State::query()->orderBy('name');
        if (! AgentScope::isNational($user) && $user->state_id !== null) {
            $stateOptions->whereKey($user->state_id);
        }

        return Inertia::render('admin/lgas', [
            'lgas' => $query
                ->paginate(50)
                ->through(fn ($l) => [
                    'id' => $l->id,
                    'name' => $l->name,
                    'code' => $l->code ?? null,
                    'state' => $l->state?->only(['id', 'name']),
                    'wards_count' => $l->wards_count,
                    'polling_units_count' => $l->polling_units_count,
                ]),
            'states' => $stateOptions->get(['id', 'name'])->all(),
        ]);
    }

    public function rbac(Request $request): Response
    {
        return Inertia::render('admin/rbac', [
            'roles' => collect(\App\Enums\UserRole::cases())->map(fn ($r) => [
                'value' => $r->value,
                'label' => $r->label(),
            ])->values()->all(),
            'permissions' => \App\Enums\Permission::catalog(),
        ]);
    }

    public function candidates(Request $request): Response
    {
        $query = ElectionCandidate::query()->with(['election', 'party', 'state']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('party', fn ($party) => $party->where('name', 'like', "%{$search}%")->orWhere('acronym', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('election_id')) {
            $query->where('election_id', $request->input('election_id'));
        }

        if ($request->filled('party_id')) {
            $query->where('party_id', $request->input('party_id'));
        }

        $candidates = $query->withCount('photos')->orderBy('name')->paginate(15)->through(fn ($c) => [
            'id' => $c->id,
            'full_name' => $c->name,
            'name' => $c->name,
            'slug' => $c->slug,
            'running_mate' => $c->running_mate,
            'bio' => $c->bio,
            'party_id' => $c->party_id,
            'party_name' => $c->party?->name,
            'party_acronym' => $c->party?->acronym,
            'election_id' => $c->election_id,
            'election_name' => $c->election?->name,
            'election_type' => $c->election?->type?->value,
            'state_id' => $c->state_id,
            'state' => $c->state?->name,
            'declared_votes' => $c->declared_votes,
            'is_demo' => (bool) $c->is_demo,
            'photo_path' => $c->photo_url,
            'created_at' => $c->created_at?->toIso8601String(),
        ]);

        return Inertia::render('admin/candidates', [
            'candidates' => $candidates,
            'elections' => Election::query()->orderByDesc('election_date')->get(['id', 'name'])->all(),
            'parties' => Party::query()->orderBy('name')->get(['id', 'name', 'acronym'])->all(),
            'states' => State::query()->orderBy('name')->get(['id', 'name', 'code'])->all(),
            'filters' => [
                'search' => $request->input('search', ''),
                'election_id' => $request->input('election_id', ''),
                'party_id' => $request->input('party_id', ''),
            ],
        ]);
    }

    public function storeCandidate(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'election_id' => ['required', 'integer', 'exists:elections,id'],
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'running_mate' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'declared_votes' => ['nullable', 'integer', 'min:0'],
            'is_demo' => ['nullable', 'boolean'],
        ]);

        abort_if(
            ElectionCandidate::query()
                ->where('election_id', $validated['election_id'])
                ->where('party_id', $validated['party_id'])
                ->where('state_id', $validated['state_id'] ?? null)
                ->exists(),
            422,
            'This party already has a candidate for the selected election and state.',
        );

        $candidate = ElectionCandidate::create([
            ...$validated,
            'slug' => \Illuminate\Support\Str::slug($validated['name']).'-'.$validated['election_id'].'-'.$validated['party_id'],
            'is_demo' => $request->boolean('is_demo', false),
        ]);

        AuditLogger::record(
            'admin.candidate_created',
            $candidate,
            null,
            ['name' => $candidate->name, 'election_id' => $candidate->election_id, 'party_id' => $candidate->party_id],
            $request->user()->id,
        );

        return back()->with('success', "Candidate {$candidate->name} created successfully.");
    }

    public function updateCandidate(Request $request, ElectionCandidate $candidate)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'election_id' => ['required', 'integer', 'exists:elections,id'],
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'running_mate' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'declared_votes' => ['nullable', 'integer', 'min:0'],
            'is_demo' => ['nullable', 'boolean'],
        ]);

        abort_if(
            ElectionCandidate::query()
                ->where('election_id', $validated['election_id'])
                ->where('party_id', $validated['party_id'])
                ->where('state_id', $validated['state_id'] ?? null)
                ->whereKeyNot($candidate->id)
                ->exists(),
            422,
            'This party already has a candidate for the selected election and state.',
        );

        $oldValues = [
            'name' => $candidate->name,
            'election_id' => $candidate->election_id,
            'party_id' => $candidate->party_id,
            'state_id' => $candidate->state_id,
        ];

        $candidate->update([
            ...$validated,
            'is_demo' => $request->boolean('is_demo', false),
        ]);

        AuditLogger::record(
            'admin.candidate_updated',
            $candidate,
            $oldValues,
            ['name' => $candidate->name, 'election_id' => $candidate->election_id, 'party_id' => $candidate->party_id, 'state_id' => $candidate->state_id],
            $request->user()->id,
        );

        return back()->with('success', "Candidate {$candidate->name} updated successfully.");
    }

    public function destroyCandidate(Request $request, ElectionCandidate $candidate)
    {
        if (PollingUnitResult::query()->where('election_candidate_id', $candidate->id)->exists()) {
            return back()->with('error', 'This candidate already has polling-unit results and cannot be deleted. Correct the record instead to preserve the audit trail.');
        }

        $candidateName = $candidate->name;
        $candidate->delete();

        AuditLogger::record(
            'admin.candidate_deleted',
            null,
            ['name' => $candidateName, 'id' => $candidate->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "Candidate {$candidateName} deleted successfully.");
    }

    public function geography(Request $request): Response
    {
        $user = $request->user();

        $statesQuery = \App\Models\State::query()
            ->withCount('lgas')
            ->orderBy('name');
        $lgasQuery = \App\Models\Lga::query()
            ->with('state')
            ->withCount(['wards', 'pollingUnits'])
            ->orderBy('name');

        if (! AgentScope::isNational($user)) {
            if ($user->state_id !== null) {
                $statesQuery->whereKey($user->state_id);
            } else {
                $statesQuery->whereRaw('1 = 0');
            }

            if ($user->lga_id !== null) {
                $lgasQuery->whereKey($user->lga_id);
            } elseif ($user->state_id !== null) {
                $lgasQuery->where('state_id', $user->state_id);
            } else {
                $lgasQuery->whereRaw('1 = 0');
            }
        }

        return Inertia::render('admin/geography', [
            'states' => $statesQuery
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'code' => $s->code,
                    'lgas_count' => $s->lgas_count,
                ]),
            'lgas' => $lgasQuery
                ->paginate(50)
                ->through(fn ($l) => [
                    'id' => $l->id,
                    'name' => $l->name,
                    'state' => $l->state?->only(['id', 'name']),
                    'wards_count' => $l->wards_count,
                    'polling_units_count' => $l->polling_units_count,
                ]),
        ]);
    }

    // ========================================================================
    // EC8 Collation Upload Pages
    // ========================================================================

    /**
     * Recent EC8 uploads visible to the signed-in officer, with proof links.
     */
    public function ec8Forms(Request $request): JsonResponse
    {
        $user = $request->user();
        $type = strtoupper((string) $request->query('type', 'EC8A'));

        $query = CollationForm::query()
            ->with(['election:id,name', 'uploader:id,first_name,middle_name,surname,name'])
            ->where('ec8_type', $type);

        if (! AgentScope::isNational($user) && $user->state_id === null && $user->lga_id === null
            && $user->ward_id === null && $user->polling_unit_id === null) {
            $query->whereRaw('1 = 0');
        }

        if ($user->state_id !== null) {
            $query->where('state_id', $user->state_id);
        }
        if ($user->lga_id !== null) {
            $query->where('lga_id', $user->lga_id);
        }
        if ($user->ward_id !== null) {
            $query->where('ward_id', $user->ward_id);
        }
        if ($user->polling_unit_id !== null) {
            $query->where('polling_unit_id', $user->polling_unit_id);
        }

        $rows = $query->latest('created_at')->limit(10)->get()->map(fn (CollationForm $form) => [
            'id' => $form->id,
            'ec8_type' => $form->ec8_type,
            'election' => $form->election?->name,
            'scope_name' => $form->scope_name,
            'level' => $form->level,
            'original_name' => $form->original_name,
            'sha256' => $form->sha256,
            'size_bytes' => $form->size_bytes,
            'created_at' => $form->created_at?->toIso8601String(),
            'uploader' => $form->uploader?->fullName(),
            'proof_url' => $form->disk === 'public' ? Storage::disk('public')->url($form->file_path) : null,
        ]);

        return response()->json([
            'data' => $rows,
            'can_manage' => $user->hasPermission(\App\Enums\Permission::SubmissionsManage),
        ]);
    }

    /**
     * Remove a collation form (super/main admins only, enforced by route
     * middleware). The assigned agent then re-uploads it.
     */
    public function destroyEc8Form(Request $request, CollationForm $collationForm): \Illuminate\Http\RedirectResponse|JsonResponse
    {
        $formId = $collationForm->id;
        $meta = [
            'ec8_type' => $collationForm->ec8_type,
            'election_id' => $collationForm->election_id,
            'scope_name' => $collationForm->scope_name,
            'uploaded_by' => $collationForm->uploaded_by,
        ];

        try {
            Storage::disk($collationForm->disk)->delete($collationForm->file_path);
        } catch (\Throwable) {
            // Best effort: the form row is removed regardless.
        }

        $collationForm->delete();

        \App\Support\AuditLogger::record(
            'ec8_form.deleted',
            null,
            $meta,
            ['deleted' => true],
            $request->user()?->id,
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => ['id' => $formId, 'deleted' => true]]);
        }

        return back()->with('success', "EC8 form removed. The assigned agent can now re-upload it.");
    }

    private function ec8Assignment(User $user): array
    {
        $level = AgentScope::levelFor($user);

        $state = $user->state_id !== null ? \App\Models\State::find($user->state_id) : null;
        $lga = $user->lga_id !== null ? \App\Models\Lga::find($user->lga_id) : null;
        $ward = $user->ward_id !== null ? \App\Models\Ward::find($user->ward_id) : null;
        $unit = $user->polling_unit_id !== null ? \App\Models\PollingUnit::find($user->polling_unit_id) : null;

        return [
            'level' => $level,
            'locked' => $level !== null && ! AgentScope::isNational($user),
            'state_name' => $state?->name,
            'lga_name' => $lga?->name,
            'ward_name' => $ward?->name,
            'polling_unit_name' => $unit?->name,
            'polling_unit_code' => $unit?->code,
            'state_id' => $user->state_id,
            'lga_id' => $user->lga_id,
            'ward_id' => $user->ward_id,
            'polling_unit_id' => $user->polling_unit_id,
        ];
    }

    /**
     * Polling-unit options for the EC8A picker. Assigned agents only need
     * their own area (the Geo API cascade supplies the rest); national
     * users get a capped, ordered list instead of the full register.
     *
     * @return array<int, array{id: int, name: string, code: string, ward_id: int, ward_name: string|null, lga_name: string|null, state_name: string|null}>
     */
    private function ec8PollingUnitOptions(User $user): array
    {
        $query = \App\Models\PollingUnit::query()
            ->with('ward.lga.state')
            ->orderBy('name');

        $level = AgentScope::levelFor($user);

        if (! AgentScope::isNational($user)) {
            $query->when($level === 'polling_unit', fn ($q) => $q->whereKey($user->polling_unit_id))
                ->when($level === 'ward', fn ($q) => $q->where('ward_id', $user->ward_id))
                ->when($level === 'lga', fn ($q) => $q->whereHas('ward', fn ($w) => $w->where('lga_id', $user->lga_id)))
                ->when($level === 'state', fn ($q) => $q->whereHas('ward.lga', fn ($l) => $l->where('state_id', $user->state_id)))
                ->when($level === null, fn ($q) => $q->whereRaw('1 = 0'));
        }

        return $query->limit(2000)
            ->get(['id', 'name', 'code', 'ward_id'])
            ->map(fn ($pu) => [
                'id' => $pu->id,
                'name' => $pu->name,
                'code' => $pu->code,
                'ward_id' => $pu->ward_id,
                'ward_name' => $pu->ward?->name,
                'lga_name' => $pu->ward?->lga?->name,
                'state_name' => $pu->ward?->lga?->state?->name,
            ])
            ->all();
    }

    /**
     * Shared EC8 tally rules, mirroring the result-submission form: ballot
     * accounting must balance exactly (issued = unused + valid + rejected
     * + spoiled) and per-party votes must sum to the declared valid total.
     */
    private function ec8TallyRules(): array
    {
        return [
            'accredited_voters' => 'nullable|integer|min:0|max:100000000',
            'ballot_papers_issued' => 'required|integer|min:0|max:100000000',
            'unused_ballot_papers' => 'required|integer|min:0|max:100000000',
            'spoiled_ballot_papers' => 'required|integer|min:0|max:100000000',
            'rejected_votes' => 'required|integer|min:0|max:100000000',
            'total_valid_votes' => 'required|integer|min:0|max:100000000',
            'candidate_votes' => 'required|array|min:1',
            'candidate_votes.*' => 'required|integer|min:0|max:100000000',
            'agent_name' => 'nullable|string|max:160',
            'agent_phone' => 'nullable|string|max:32',
            'presiding_officer_name' => 'nullable|string|max:160',
            'presiding_officer_phone' => 'nullable|string|max:32',
            'result_announced_at' => 'nullable|date',
            'gps_latitude' => 'nullable|numeric|between:-90,90',
            'gps_longitude' => 'nullable|numeric|between:-180,180',
        ];
    }

    /**
     * Validate tally arithmetic + ballot membership and return the persistable
     * tally attributes for a collation form.
     *
     * @return array<string, mixed>
     */
    private function validateEc8Tally(Request $request, int $electionId, ?int $stateId): array
    {
        $candidateVotes = collect($request->input('candidate_votes', []))
            ->map(fn ($v) => (int) $v)
            ->all();
        $sum = array_sum($candidateVotes);
        $declared = (int) $request->input('total_valid_votes', 0);

        if ($sum !== $declared) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'total_valid_votes' => 'Total valid votes must equal the sum of candidate votes.',
            ]);
        }

        $partyIds = \App\Models\ElectionCandidate::query()
            ->where('election_id', $electionId)
            ->when($stateId !== null, function ($q) use ($stateId): void {
                // State-scoped ballot when present; national ballots (null
                // state_id) still count, mirroring the submission flow.
                $q->where(function ($inner) use ($stateId): void {
                    $inner->whereNull('state_id')->orWhere('state_id', $stateId);
                });
            })
            ->pluck('party_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        if ($partyIds === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'election_id' => 'No candidates have been published for this election yet, so a tally cannot be uploaded.',
            ]);
        }

        foreach (array_keys($candidateVotes) as $partyId) {
            if (! in_array((int) $partyId, $partyIds, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'candidate_votes' => 'One or more selected parties are not on this ballot.',
                ]);
            }
        }

        $used = $declared + (int) $request->input('rejected_votes', 0) + (int) $request->input('spoiled_ballot_papers', 0);

        if ((int) $request->input('unused_ballot_papers', 0) + $used !== (int) $request->input('ballot_papers_issued', 0)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ballot_papers_issued' => 'Ballot papers issued must equal unused ballot papers plus total used ballot papers.',
            ]);
        }

        return [
            'accredited_voters' => $request->input('accredited_voters') !== null ? (int) $request->input('accredited_voters') : null,
            'ballot_papers_issued' => (int) $request->input('ballot_papers_issued'),
            'unused_ballot_papers' => (int) $request->input('unused_ballot_papers'),
            'spoiled_ballot_papers' => (int) $request->input('spoiled_ballot_papers'),
            'rejected_votes' => (int) $request->input('rejected_votes'),
            'total_valid_votes' => $declared,
            'candidate_votes' => $candidateVotes,
            'candidate_agents' => null,
            'agent_name' => ($request->input('agent_name') ?: null) ?? $request->user()?->fullName(),
            'agent_phone' => $request->input('agent_phone') ?: null,
            'presiding_officer_name' => $request->input('presiding_officer_name') ?: null,
            'presiding_officer_phone' => $request->input('presiding_officer_phone') ?: null,
            'result_announced_at' => $request->input('result_announced_at') ?: null,
            'gps_latitude' => $request->input('gps_latitude') !== null ? (float) $request->input('gps_latitude') : null,
            'gps_longitude' => $request->input('gps_longitude') !== null ? (float) $request->input('gps_longitude') : null,
        ];
    }

    /**
     * Ballot (party) options for an election, optionally scoped to a state.
     *
     * @return array<int, array{party_id: int, party_name: string, acronym: string|null, candidate_name: string|null}>
     */
    private function ec8BallotOptions(int $electionId, ?int $stateId = null): array
    {
        return \App\Models\ElectionCandidate::query()
            ->where('election_id', $electionId)
            ->when($stateId !== null, fn ($q) => $q->where('state_id', $stateId))
            ->with('party:id,name,acronym')
            ->orderBy('name')
            ->get(['id', 'party_id', 'name', 'state_id'])
            ->map(fn ($c) => [
                'party_id' => $c->party_id,
                'party_name' => $c->party?->name ?? 'Unknown party',
                'acronym' => $c->party?->acronym,
                'candidate_name' => $c->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Elections an agent may pick on EC8 forms: only those relevant to their
     * assignment — state elections in their own state plus national
     * elections (state_id null). National officers see every election.
     * Unplaced non-agent accounts also see all (legacy behaviour); unplaced
     * agents see none until placed.
     *
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Election>
     */
    private function ec8ElectionQuery(User $user)
    {
        $query = \App\Models\Election::query()->orderByDesc('election_date');

        if (AgentScope::isNational($user)) {
            return $query;
        }

        if ($user->state_id !== null) {
            return $query->where(function ($q) use ($user): void {
                $q->whereNull('state_id')->orWhere('state_id', $user->state_id);
            });
        }

        return AgentScope::isAgentRole($user) ? $query->whereRaw('1 = 0') : $query;
    }

    private function assertEc8ElectionInScope(Request $request, int $electionId): void
    {
        $user = $request->user();
        if (AgentScope::isNational($user) || $user->state_id === null) {
            return;
        }

        $election = \App\Models\Election::find($electionId);
        if ($election !== null && $election->state_id !== null && (int) $election->state_id !== (int) $user->state_id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'election_id' => 'This election is not for your assigned state.',
            ]);
        }
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function ec8ElectionOptions(User $user): array
    {
        return $this->ec8ElectionQuery($user)->get(['id', 'name'])->all();
    }

    /**
     * @return array<int|string, array<int, array{party_id: int, party_name: string, acronym: string|null, candidate_name: string|null}>>
     */
    private function ec8BallotOptionMap(User $user): array
    {
        return $this->ec8ElectionQuery($user)
            ->get(['id', 'state_id'])
            ->mapWithKeys(fn ($e) => [$e->id => $this->ec8BallotOptions($e->id, $e->state_id !== null ? (int) $e->state_id : null)])
            ->all();
    }

    public function ec8a(Request $request): Response
    {
        return Inertia::render('admin/ec8a', [
            'elections' => $this->ec8ElectionOptions($request->user()),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
            'assignment' => $this->ec8Assignment($request->user()),
            'pollingUnits' => $this->ec8PollingUnitOptions($request->user()),
            'ballotOptions' => $this->ec8BallotOptionMap($request->user()),
        ]);
    }

    public function storeEc8a(Request $request)
    {
        $request->validate([
            'election_id' => 'required|integer|exists:elections,id',
            'polling_unit_id' => 'required|integer|exists:polling_units,id',
            'evidence_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'notes' => 'nullable|string|max:5000',
            ...$this->ec8TallyRules(),
        ]);

        $pollingUnit = \App\Models\PollingUnit::find($request->polling_unit_id);

        if (! AgentScope::canSubmitForPollingUnit($request->user(), $pollingUnit)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'polling_unit_id' => AgentScope::rejectionMessage($request->user()),
            ]);
        }

        $ward = \App\Models\Ward::find($pollingUnit->ward_id);
        $lga = \App\Models\Lga::find($ward->lga_id);
        $this->assertEc8ElectionInScope($request, (int) $request->election_id);
        $tally = $this->validateEc8Tally($request, (int) $request->election_id, $lga->state_id);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'polling_unit',
            'ec8_type' => 'EC8A',
            'state_id' => $lga->state_id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $request->polling_unit_id,
            ...$tally,
            'notes' => $request->notes,
            'file_path' => $request->file('evidence_file')->store('ec8a', 'public'),
            'original_name' => $request->file('evidence_file')->getClientOriginalName(),
            'mime_type' => $request->file('evidence_file')->getMimeType(),
            'size_bytes' => $request->file('evidence_file')->getSize(),
            'sha256' => hash_file('sha256', $request->file('evidence_file')->getRealPath()),
            'disk' => 'public',
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::record('ec8a_upload', $form, null, [
            'form_id' => $form->id,
            'polling_unit_id' => $request->polling_unit_id,
        ], $request->user()->id);

        return back()->with('success', 'EC8A Polling Unit Results uploaded successfully.');
    }

    public function ec8b(Request $request): Response
    {
        return Inertia::render('admin/ec8b', [
            'elections' => $this->ec8ElectionOptions($request->user()),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
            'lgas' => \App\Models\Lga::query()
                ->with('state')
                ->orderBy('name')
                ->get(['id', 'name', 'state_id'])
                ->all(),
            'assignment' => $this->ec8Assignment($request->user()),
            'ballotOptions' => $this->ec8BallotOptionMap($request->user()),
        ]);
    }

    public function storeEc8b(Request $request)
    {
        $request->validate([
            'election_id' => 'required|integer|exists:elections,id',
            'lga_id' => 'required|integer|exists:lgas,id',
            'ward_id' => 'required|integer|exists:wards,id',
            'total_polling_units' => 'required|integer|min:0|max:100000',
            'polling_units_reported' => 'required|integer|min:0|max:100000|lte:total_polling_units',
            'evidence_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'notes' => 'nullable|string|max:5000',
            ...$this->ec8TallyRules(),
        ]);

        $wardForUpload = \App\Models\Ward::find($request->ward_id);
        if ((int) $wardForUpload->lga_id !== (int) $request->lga_id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ward_id' => 'The selected ward does not belong to the selected LGA.',
            ]);
        }

        if (! AgentScope::canAccessWard($request->user(), $wardForUpload)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ward_id' => 'This ward is outside your assigned area. Ward agents can only upload EC8B forms for their assigned ward.',
            ]);
        }

        $this->assertEc8ElectionInScope($request, (int) $request->election_id);
        $tally = $this->validateEc8Tally($request, (int) $request->election_id, (int) \App\Models\Lga::find($request->lga_id)->state_id);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'ward',
            'ec8_type' => 'EC8B',
            'state_id' => \App\Models\Lga::find($request->lga_id)->state_id,
            'lga_id' => $request->lga_id,
            'ward_id' => $request->ward_id,
            'total_units' => $request->total_polling_units,
            'units_reported' => $request->polling_units_reported,
            ...$tally,
            'notes' => $request->notes,
            'file_path' => $request->file('evidence_file')->store('ec8b', 'public'),
            'original_name' => $request->file('evidence_file')->getClientOriginalName(),
            'mime_type' => $request->file('evidence_file')->getMimeType(),
            'size_bytes' => $request->file('evidence_file')->getSize(),
            'sha256' => hash_file('sha256', $request->file('evidence_file')->getRealPath()),
            'disk' => 'public',
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::record('ec8b_upload', $form, null, [
            'form_id' => $form->id,
            'lga_id' => $request->lga_id,
            'ward_id' => $request->ward_id,
        ], $request->user()->id);

        return back()->with('success', 'EC8B Ward Summary uploaded successfully.');
    }

    public function ec8c(Request $request): Response
    {
        return Inertia::render('admin/ec8c', [
            'elections' => $this->ec8ElectionOptions($request->user()),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
            'lgas' => \App\Models\Lga::query()
                ->with('state')
                ->orderBy('name')
                ->get(['id', 'name', 'state_id'])
                ->all(),
            'assignment' => $this->ec8Assignment($request->user()),
            'ballotOptions' => $this->ec8BallotOptionMap($request->user()),
        ]);
    }

    public function storeEc8c(Request $request)
    {
        $request->validate([
            'election_id' => 'required|integer|exists:elections,id',
            'lga_id' => 'required|integer|exists:lgas,id',
            'total_wards' => 'required|integer|min:0|max:100000',
            'wards_reported' => 'required|integer|min:0|max:100000|lte:total_wards',
            'evidence_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'notes' => 'nullable|string|max:5000',
            ...$this->ec8TallyRules(),
        ]);

        $lgaForUpload = \App\Models\Lga::find($request->lga_id);
        if (! AgentScope::canAccessLga($request->user(), $lgaForUpload->id, $lgaForUpload->state_id)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'lga_id' => 'This LGA is outside your assigned area. LGA agents can only upload EC8C forms for their assigned LGA.',
            ]);
        }

        $this->assertEc8ElectionInScope($request, (int) $request->election_id);
        $tally = $this->validateEc8Tally($request, (int) $request->election_id, (int) $lgaForUpload->state_id);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'lga',
            'ec8_type' => 'EC8C',
            'state_id' => \App\Models\Lga::find($request->lga_id)->state_id,
            'lga_id' => $request->lga_id,
            'total_units' => $request->total_wards,
            'units_reported' => $request->wards_reported,
            ...$tally,
            'notes' => $request->notes,
            'file_path' => $request->file('evidence_file')->store('ec8c', 'public'),
            'original_name' => $request->file('evidence_file')->getClientOriginalName(),
            'mime_type' => $request->file('evidence_file')->getMimeType(),
            'size_bytes' => $request->file('evidence_file')->getSize(),
            'sha256' => hash_file('sha256', $request->file('evidence_file')->getRealPath()),
            'disk' => 'public',
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::record('ec8c_upload', $form, null, [
            'form_id' => $form->id,
            'lga_id' => $request->lga_id,
        ], $request->user()->id);

        return back()->with('success', 'EC8C LGA Summary uploaded successfully.');
    }

    public function ec8d(Request $request): Response
    {
        return Inertia::render('admin/ec8d', [
            'elections' => $this->ec8ElectionOptions($request->user()),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
            'assignment' => $this->ec8Assignment($request->user()),
            'ballotOptions' => $this->ec8BallotOptionMap($request->user()),
        ]);
    }

    public function storeEc8d(Request $request)
    {
        $request->validate([
            'election_id' => 'required|integer|exists:elections,id',
            'state_id' => 'required|integer|exists:states,id',
            'total_lgas' => 'required|integer|min:0|max:100000',
            'lgas_reported' => 'required|integer|min:0|max:100000|lte:total_lgas',
            'evidence_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'notes' => 'nullable|string|max:5000',
            ...$this->ec8TallyRules(),
        ]);

        if (! AgentScope::canAccessState($request->user(), (int) $request->state_id)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'state_id' => 'This state is outside your assigned area. State agents can only upload EC8D forms for their assigned state.',
            ]);
        }

        $this->assertEc8ElectionInScope($request, (int) $request->election_id);
        $tally = $this->validateEc8Tally($request, (int) $request->election_id, (int) $request->state_id);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'state',
            'ec8_type' => 'EC8D',
            'state_id' => $request->state_id,
            'total_units' => $request->total_lgas,
            'units_reported' => $request->lgas_reported,
            ...$tally,
            'notes' => $request->notes,
            'file_path' => $request->file('evidence_file')->store('ec8d', 'public'),
            'original_name' => $request->file('evidence_file')->getClientOriginalName(),
            'mime_type' => $request->file('evidence_file')->getMimeType(),
            'size_bytes' => $request->file('evidence_file')->getSize(),
            'sha256' => hash_file('sha256', $request->file('evidence_file')->getRealPath()),
            'disk' => 'public',
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::record('ec8d_upload', $form, null, [
            'form_id' => $form->id,
            'state_id' => $request->state_id,
        ], $request->user()->id);

        return back()->with('success', 'EC8D State Summary uploaded successfully.');
    }

    public function ec8e(Request $request): Response
    {
        return Inertia::render('admin/ec8e', [
            'elections' => $this->ec8ElectionOptions($request->user()),
            'assignment' => $this->ec8Assignment($request->user()),
            'ballotOptions' => $this->ec8BallotOptionMap($request->user()),
        ]);
    }

    public function storeEc8e(Request $request)
    {
        $request->validate([
            'election_id' => 'required|integer|exists:elections,id',
            'total_states' => 'required|integer|min:0|max:100000',
            'states_reported' => 'required|integer|min:0|max:100000|lte:total_states',
            'evidence_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'notes' => 'nullable|string|max:5000',
            ...$this->ec8TallyRules(),
        ]);

        abort_unless($request->user()->isSuperAdmin() || $request->user()->hasPermission(Permission::NationalSummaryUploadEc8e->value), 403, 'Only national officers may upload the EC8E national collation form.');

        $tally = $this->validateEc8Tally($request, (int) $request->election_id, null);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'national',
            'ec8_type' => 'EC8E',
            'state_id' => null,
            'lga_id' => null,
            'ward_id' => null,
            'total_units' => $request->total_states,
            'units_reported' => $request->states_reported,
            ...$tally,
            'notes' => $request->notes,
            'file_path' => $request->file('evidence_file')->store('ec8e', 'public'),
            'original_name' => $request->file('evidence_file')->getClientOriginalName(),
            'mime_type' => $request->file('evidence_file')->getMimeType(),
            'size_bytes' => $request->file('evidence_file')->getSize(),
            'sha256' => hash_file('sha256', $request->file('evidence_file')->getRealPath()),
            'disk' => 'public',
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::record('ec8e_upload', $form, null, [
            'form_id' => $form->id,
            'total_states' => $request->total_states,
            'states_reported' => $request->states_reported,
        ], $request->user()->id);

        return back()->with('success', 'EC8E National Collation uploaded successfully.');
    }

    public function storeState(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10', 'unique:states,code'],
        ]);

        $state = State::create([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
        ]);

        AuditLogger::record(
            'admin.state_created',
            $state,
            null,
            ['name' => $state->name, 'code' => $state->code],
            $request->user()->id,
        );

        return back()->with('success', "State {$state->name} created successfully.");
    }

    public function updateState(Request $request, State $state)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10', Rule::unique('states')->ignore($state->id)],
        ]);

        $old = ['name' => $state->name, 'code' => $state->code];

        $state->update([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
        ]);

        AuditLogger::record(
            'admin.state_updated',
            $state,
            $old,
            ['name' => $state->name, 'code' => $state->code],
            $request->user()->id,
        );

        return back()->with('success', "State {$state->name} updated successfully.");
    }

    public function destroyState(Request $request, State $state)
    {
        if ($state->lgas()->exists()) {
            return back()->with('error', "Cannot delete {$state->name}: it still has LGAs. Remove them first.");
        }

        $stateName = $state->name;
        $state->delete();

        AuditLogger::record(
            'admin.state_deleted',
            null,
            ['name' => $stateName, 'id' => $state->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "State {$stateName} deleted successfully.");
    }

    public function storeLga(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', 'unique:lgas,code'],
            'state_id' => ['required', 'integer', 'exists:states,id'],
        ]);

        $lga = Lga::create([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'state_id' => $request->input('state_id'),
        ]);

        AuditLogger::record(
            'admin.lga_created',
            $lga,
            null,
            ['name' => $lga->name, 'code' => $lga->code, 'state_id' => $lga->state_id],
            $request->user()->id,
        );

        return back()->with('success', "LGA {$lga->name} created successfully.");
    }

    public function updateLga(Request $request, Lga $lga)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', Rule::unique('lgas')->ignore($lga->id)],
            'state_id' => ['required', 'integer', 'exists:states,id'],
        ]);

        $old = ['name' => $lga->name, 'code' => $lga->code, 'state_id' => $lga->state_id];

        $lga->update([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'state_id' => $request->input('state_id'),
        ]);

        AuditLogger::record(
            'admin.lga_updated',
            $lga,
            $old,
            ['name' => $lga->name, 'code' => $lga->code, 'state_id' => $lga->state_id],
            $request->user()->id,
        );

        return back()->with('success', "LGA {$lga->name} updated successfully.");
    }

    public function destroyLga(Request $request, Lga $lga)
    {
        if ($lga->wards()->exists()) {
            return back()->with('error', "Cannot delete {$lga->name}: it still has wards. Remove them first.");
        }

        $lgaName = $lga->name;
        $lga->delete();

        AuditLogger::record(
            'admin.lga_deleted',
            null,
            ['name' => $lgaName, 'id' => $lga->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "LGA {$lgaName} deleted successfully.");
    }

    public function wards(Request $request): Response
    {
        $user = $request->user();
        $this->abortIfStateFilterOutOfScope($user, $request->input('state_id'));
        $this->abortIfLgaFilterOutOfScope($user, $request->input('lga_id'));
        $this->abortIfWardFilterOutOfScope($user, $request->input('ward_id'));

        $query = Ward::query()
            ->with(['lga.state'])
            ->withCount('pollingUnits')
            ->orderBy('name');

        if ($request->filled('state_id')) {
            $query->whereHas('lga', fn ($q) => $q->where('state_id', $request->input('state_id')));
        }
        if ($request->filled('lga_id')) {
            $query->where('lga_id', $request->input('lga_id'));
        }

        if (! AgentScope::isNational($user)) {
            if ($user->polling_unit_id !== null) {
                $unit = PollingUnit::query()->find($user->polling_unit_id);
                $unit?->ward_id ? $query->whereKey($unit->ward_id) : $query->whereRaw('1 = 0');
            } elseif ($user->ward_id !== null) {
                $query->whereKey($user->ward_id);
            } elseif ($user->lga_id !== null) {
                $query->where('lga_id', $user->lga_id);
            } elseif ($user->state_id !== null) {
                $query->whereHas('lga', fn ($q) => $q->where('state_id', $user->state_id));
            } elseif (AgentScope::isAgentRole($user)) {
                $query->whereRaw('1 = 0');
            }
        }

        $wards = $query->paginate(50)->through(fn ($w) => [
            'id' => $w->id,
            'name' => $w->name,
            'code' => $w->code,
            'lga' => $w->lga?->only(['id', 'name', 'code']),
            'state' => $w->lga?->state?->only(['id', 'name', 'code']),
            'polling_units_count' => $w->polling_units_count,
        ]);

        $stateOptions = State::query()->orderBy('name');
        if (! AgentScope::isNational($user) && $user->state_id !== null) {
            $stateOptions->whereKey($user->state_id);
        }
        $lgaOptions = Lga::query()->with('state')->orderBy('name');
        if (! AgentScope::isNational($user)) {
            if ($user->lga_id !== null) {
                $lgaOptions->whereKey($user->lga_id);
            } elseif ($user->state_id !== null) {
                $lgaOptions->where('state_id', $user->state_id);
            }
        }

        return Inertia::render('admin/wards', [
            'wards' => $wards,
            'states' => $stateOptions->get(['id', 'name'])->all(),
            'lgas' => $lgaOptions->get(['id', 'name', 'state_id'])->all(),
            'filters' => [
                'state_id' => $request->input('state_id', ''),
                'lga_id' => $request->input('lga_id', ''),
            ],
        ]);
    }

    public function storeWard(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', 'unique:wards,code'],
            'lga_id' => ['required', 'integer', 'exists:lgas,id'],
        ]);

        $ward = Ward::create([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'lga_id' => $request->input('lga_id'),
        ]);

        AuditLogger::record(
            'admin.ward_created',
            $ward,
            null,
            ['name' => $ward->name, 'code' => $ward->code, 'lga_id' => $ward->lga_id],
            $request->user()->id,
        );

        return back()->with('success', "Ward {$ward->name} created successfully.");
    }

    public function updateWard(Request $request, Ward $ward)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', Rule::unique('wards')->ignore($ward->id)],
            'lga_id' => ['required', 'integer', 'exists:lgas,id'],
        ]);

        $old = ['name' => $ward->name, 'code' => $ward->code, 'lga_id' => $ward->lga_id];

        $ward->update([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'lga_id' => $request->input('lga_id'),
        ]);

        AuditLogger::record(
            'admin.ward_updated',
            $ward,
            $old,
            ['name' => $ward->name, 'code' => $ward->code, 'lga_id' => $ward->lga_id],
            $request->user()->id,
        );

        return back()->with('success', "Ward {$ward->name} updated successfully.");
    }

    public function destroyWard(Request $request, Ward $ward)
    {
        if ($ward->pollingUnits()->exists()) {
            return back()->with('error', "Cannot delete {$ward->name}: it still has polling units. Remove them first.");
        }

        $wardName = $ward->name;
        $ward->delete();

        AuditLogger::record(
            'admin.ward_deleted',
            null,
            ['name' => $wardName, 'id' => $ward->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "Ward {$wardName} deleted successfully.");
    }

    public function pollingUnits(Request $request): Response
    {
        $user = $request->user();
        $this->abortIfStateFilterOutOfScope($user, $request->input('state_id'));
        $this->abortIfLgaFilterOutOfScope($user, $request->input('lga_id'));
        $this->abortIfWardFilterOutOfScope($user, $request->input('ward_id'));

        $query = PollingUnit::query()->with(['ward.lga.state'])->orderBy('name');

        if ($request->filled('state_id')) {
            $query->whereHas('ward.lga', fn ($q) => $q->where('state_id', $request->input('state_id')));
        }
        if ($request->filled('lga_id')) {
            $query->whereHas('ward', fn ($q) => $q->where('lga_id', $request->input('lga_id')));
        }
        if ($request->filled('ward_id')) {
            $query->where('ward_id', $request->input('ward_id'));
        }

        if (! AgentScope::isNational($user)) {
            if ($user->polling_unit_id !== null) {
                $query->whereKey($user->polling_unit_id);
            } elseif ($user->ward_id !== null) {
                $query->where('ward_id', $user->ward_id);
            } elseif ($user->lga_id !== null) {
                $query->whereHas('ward', fn ($q) => $q->where('lga_id', $user->lga_id));
            } elseif ($user->state_id !== null) {
                $query->whereHas('ward.lga', fn ($q) => $q->where('state_id', $user->state_id));
            } elseif (AgentScope::isAgentRole($user)) {
                $query->whereRaw('1 = 0');
            }
        }

        $units = $query->paginate(50)->through(fn ($pu) => [
            'id' => $pu->id,
            'name' => $pu->name,
            'code' => $pu->code,
            'registered_voters' => $pu->registered_voters,
            'ward' => $pu->ward?->only(['id', 'name', 'code']),
            'lga' => $pu->ward?->lga?->only(['id', 'name', 'code']),
            'state' => $pu->ward?->lga?->state?->only(['id', 'name', 'code']),
        ]);

        $stateOptions = State::query()->orderBy('name');
        $lgaOptions = Lga::query()->with('state')->orderBy('name');
        $wardOptions = Ward::query()->with('lga.state')->orderBy('name')->limit(500);
        if (! AgentScope::isNational($user)) {
            if ($user->state_id !== null) {
                $stateOptions->whereKey($user->state_id);
                $lgaOptions->where('state_id', $user->state_id);
                $wardOptions->whereHas('lga', fn ($q) => $q->where('state_id', $user->state_id));
            }
            if ($user->lga_id !== null) {
                $lgaOptions->whereKey($user->lga_id);
                $wardOptions->where('lga_id', $user->lga_id);
            }
            if ($user->ward_id !== null) {
                $wardOptions->whereKey($user->ward_id);
            }
        }

        return Inertia::render('admin/polling-units', [
            'pollingUnits' => $units,
            'states' => $stateOptions->get(['id', 'name'])->all(),
            'lgas' => $lgaOptions->get(['id', 'name', 'state_id'])->all(),
            'wards' => $wardOptions->get(['id', 'name', 'lga_id'])->all(),
            'filters' => [
                'state_id' => $request->input('state_id', ''),
                'lga_id' => $request->input('lga_id', ''),
                'ward_id' => $request->input('ward_id', ''),
            ],
        ]);
    }

    public function storePollingUnit(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:30', 'unique:polling_units,code'],
            'ward_id' => ['required', 'integer', 'exists:wards,id'],
            'registered_voters' => ['nullable', 'integer', 'min:0'],
        ]);

        $unit = PollingUnit::create([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'ward_id' => $request->input('ward_id'),
            'registered_voters' => $request->integer('registered_voters', 0),
        ]);

        AuditLogger::record(
            'admin.polling_unit_created',
            $unit,
            null,
            ['name' => $unit->name, 'code' => $unit->code, 'ward_id' => $unit->ward_id],
            $request->user()->id,
        );

        return back()->with('success', "Polling unit {$unit->name} created successfully.");
    }

    public function updatePollingUnit(Request $request, PollingUnit $pollingUnit)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:30', Rule::unique('polling_units')->ignore($pollingUnit->id)],
            'ward_id' => ['required', 'integer', 'exists:wards,id'],
            'registered_voters' => ['nullable', 'integer', 'min:0'],
        ]);

        $old = ['name' => $pollingUnit->name, 'code' => $pollingUnit->code, 'ward_id' => $pollingUnit->ward_id];

        $pollingUnit->update([
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'ward_id' => $request->input('ward_id'),
            'registered_voters' => $request->integer('registered_voters', 0),
        ]);

        AuditLogger::record(
            'admin.polling_unit_updated',
            $pollingUnit,
            $old,
            ['name' => $pollingUnit->name, 'code' => $pollingUnit->code, 'ward_id' => $pollingUnit->ward_id],
            $request->user()->id,
        );

        return back()->with('success', "Polling unit {$pollingUnit->name} updated successfully.");
    }

    public function destroyPollingUnit(Request $request, PollingUnit $pollingUnit)
    {
        if ($pollingUnit->submissions()->exists() || PollingUnitResult::query()->where('polling_unit_id', $pollingUnit->id)->exists()) {
            return back()->with('error', "Cannot delete {$pollingUnit->name}: it has submissions or results. Archive instead.");
        }

        $unitName = $pollingUnit->name;
        $pollingUnit->delete();

        AuditLogger::record(
            'admin.polling_unit_deleted',
            null,
            ['name' => $unitName, 'id' => $pollingUnit->id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "Polling unit {$unitName} deleted successfully.");
    }

    private function abortIfStateFilterOutOfScope(User $user, mixed $stateId): void
    {
        if (AgentScope::isNational($user) || $stateId === null || $stateId === '') {
            return;
        }

        if ($user->state_id !== null) {
            if ((int) $stateId !== (int) $user->state_id) {
                abort(403, 'That state is outside your assigned area.');
            }

            return;
        }

        if (AgentScope::levelFor($user) !== null || AgentScope::isAgentRole($user)) {
            abort(403, 'That state is outside your assigned area.');
        }
    }

    private function abortIfLgaFilterOutOfScope(User $user, mixed $lgaId): void
    {
        if (AgentScope::isNational($user) || $lgaId === null || $lgaId === '') {
            return;
        }

        $lgaId = (int) $lgaId;

        if ($user->lga_id !== null) {
            if ($lgaId !== (int) $user->lga_id) {
                abort(403, 'That LGA is outside your assigned area.');
            }

            return;
        }

        if ($user->ward_id !== null) {
            $ward = Ward::query()->find($user->ward_id);
            if ($ward === null || (int) $ward->lga_id !== $lgaId) {
                abort(403, 'That LGA is outside your assigned area.');
            }

            return;
        }

        if ($user->polling_unit_id !== null) {
            $unit = PollingUnit::query()->with('ward')->find($user->polling_unit_id);
            if ($unit === null || (int) ($unit->ward?->lga_id ?? 0) !== $lgaId) {
                abort(403, 'That LGA is outside your assigned area.');
            }

            return;
        }

        if ($user->state_id !== null) {
            $lga = Lga::query()->find($lgaId);
            if ($lga === null || (int) $lga->state_id !== (int) $user->state_id) {
                abort(403, 'That LGA is outside your assigned area.');
            }

            return;
        }

        if (AgentScope::isAgentRole($user)) {
            abort(403, 'That LGA is outside your assigned area.');
        }
    }

    private function abortIfWardFilterOutOfScope(User $user, mixed $wardId): void
    {
        if (AgentScope::isNational($user) || $wardId === null || $wardId === '') {
            return;
        }

        $wardId = (int) $wardId;

        if ($user->ward_id !== null) {
            if ($wardId !== (int) $user->ward_id) {
                abort(403, 'That ward is outside your assigned area.');
            }

            return;
        }

        if ($user->polling_unit_id !== null) {
            $unit = PollingUnit::query()->find($user->polling_unit_id);
            if ($unit === null || (int) $unit->ward_id !== $wardId) {
                abort(403, 'That ward is outside your assigned area.');
            }

            return;
        }

        $ward = Ward::query()->with('lga')->find($wardId);

        if ($user->lga_id !== null) {
            if ($ward === null || (int) $ward->lga_id !== (int) $user->lga_id) {
                abort(403, 'That ward is outside your assigned area.');
            }

            return;
        }

        if ($user->state_id !== null) {
            if ($ward === null || (int) ($ward->lga?->state_id ?? 0) !== (int) $user->state_id) {
                abort(403, 'That ward is outside your assigned area.');
            }

            return;
        }

        if (AgentScope::isAgentRole($user)) {
            abort(403, 'That ward is outside your assigned area.');
        }
    }

    /**
     * @return array{state_id: int|null, lga_id: int|null, ward_id: int|null, polling_unit_id: int|null}
     */
    private function placementFromRequest(Request $request, ?User $existing = null): array
    {
        $placement = [];

        foreach (['state_id', 'lga_id', 'ward_id', 'polling_unit_id'] as $key) {
            if ($request->exists($key)) {
                $value = $request->input($key);
                $placement[$key] = ($value === null || $value === '') ? null : (int) $value;
            } else {
                $placement[$key] = $existing?->{$key} !== null ? (int) $existing->{$key} : null;
            }
        }

        return $placement;
    }

    /**
     * @param  array{state_id: int|null, lga_id: int|null, ward_id: int|null, polling_unit_id: int|null}  $placement
     */
    private function assertPlacementConsistent(array $placement, ?string $role): void
    {
        $errors = [];

        if (! empty($placement['state_id']) && ! empty($placement['lga_id'])) {
            $lga = Lga::query()->find($placement['lga_id']);
            if ($lga !== null && (int) $lga->state_id !== (int) $placement['state_id']) {
                $errors['lga_id'] = 'The selected LGA does not belong to the selected state.';
            }
        }

        if (! empty($placement['lga_id']) && ! empty($placement['ward_id'])) {
            $ward = Ward::query()->find($placement['ward_id']);
            if ($ward !== null && (int) $ward->lga_id !== (int) $placement['lga_id']) {
                $errors['ward_id'] = 'The selected ward does not belong to the selected LGA.';
            }
        }

        if (! empty($placement['ward_id']) && ! empty($placement['polling_unit_id'])) {
            $unit = PollingUnit::query()->find($placement['polling_unit_id']);
            if ($unit !== null && (int) $unit->ward_id !== (int) $placement['ward_id']) {
                $errors['polling_unit_id'] = 'The selected polling unit does not belong to the selected ward.';
            }
        }

        $required = match ($role) {
            UserRole::Agent->value => ['polling_unit_id', 'a polling unit'],
            UserRole::SuperAgent->value => ['ward_id', 'a ward'],
            UserRole::LgaAdmin->value => ['lga_id', 'an LGA'],
            UserRole::StateAdmin->value => ['state_id', 'a state'],
            default => null,
        };

        if ($required !== null && empty($placement[$required[0]])) {
            $errors[$required[0]] = "A {$required[1]} assignment is required for this role so the officer can only work in their assigned area.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function roleExists(string $slug): bool
    {
        return UserRole::tryFrom($slug) !== null
            || Role::query()->where('slug', $slug)->exists();
    }
}
