<?php

namespace App\Http\Controllers\Admin;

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
use App\Models\ResultSubmission;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $user = $request->user();

        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status', 'active')->count(),
            'suspended_users' => User::where('status', 'suspended')->count(),
            'total_elections' => Election::count(),
            'upcoming_elections' => Election::where('status', 'upcoming')->count(),
            'archived_elections' => Election::where('status', 'archived')->count(),
            'total_submissions' => ResultSubmission::count(),
            'pending_submissions' => ResultSubmission::where('status', 'pending')->count(),
            'verified_submissions' => ResultSubmission::where('status', 'verified')->count(),
            'rejected_submissions' => ResultSubmission::where('status', 'rejected')->count(),
            'total_parties' => Party::where('is_active', true)->count(),
            'total_candidates' => ElectionCandidate::count(),
            'total_audit_logs' => AuditLog::count(),
            'total_states' => State::count(),
            'total_lgas' => Lga::count(),
            'total_polling_units' => PollingUnit::count(),
        ];

        return Inertia::render('admin/dashboard', [
            'stats' => $stats,
        ]);
    }

    public function users(Request $request): Response
    {
        $query = User::query()->with('party');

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
            'status' => $u->status->value,
            'status_label' => $u->status->label(),
            'party' => $u->party?->only(['name', 'acronym']),
            'phone' => $u->phone,
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'created_at' => $u->created_at->toIso8601String(),
        ]);

        return Inertia::render('admin/users', [
            'users' => $users,
            'roles' => collect(\App\Enums\UserRole::cases())->map(fn ($r) => [
                'value' => $r->value,
                'label' => $r->label(),
            ])->values()->all(),
            'statuses' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'suspended', 'label' => 'Suspended'],
            ],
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
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string'],
            'status' => ['required', 'string'],
            'party_id' => ['nullable', 'exists:parties,id'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        $user = User::create([
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'password' => Hash::make($request->input('password')),
            'role' => $request->input('role'),
            'status' => $request->input('status'),
            'party_id' => $request->input('party_id'),
            'phone' => $request->input('phone'),
        ]);

        AuditLogger::record(
            'admin.user_created',
            $user,
            null,
            ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value],
            $request->user()->id,
        );

        return back()->with('success', "User {$user->name} created successfully.");
    }

    public function updateUser(Request $request, User $user)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'role' => ['required', 'string'],
            'status' => ['required', 'string'],
            'party_id' => ['nullable', 'exists:parties,id'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        $oldValues = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'status' => $user->status->value,
            'party_id' => $user->party_id,
        ];

        $user->update([
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'role' => $request->input('role'),
            'status' => $request->input('status'),
            'party_id' => $request->input('party_id'),
            'phone' => $request->input('phone'),
        ]);

        AuditLogger::record(
            'admin.user_updated',
            $user,
            $oldValues,
            ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value, 'status' => $user->status->value],
            $request->user()->id,
        );

        return back()->with('success', "User {$user->name} updated successfully.");
    }

    public function destroyUser(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot delete your own account.');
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
        $parties = Party::query()->orderBy('name')->paginate(15)->through(fn ($p) => [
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
        $elections = Election::query()->withCount('candidates')->orderByDesc('election_date')->paginate(15)->through(fn ($e) => [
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
            'type' => ['required', 'string'],
            'election_date' => ['required', 'date'],
            'status' => ['required', 'string'],
            'description' => ['nullable', 'string'],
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
            'type' => ['required', 'string'],
            'election_date' => ['required', 'date'],
            'status' => ['required', 'string'],
            'description' => ['nullable', 'string'],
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
        $query = ResultSubmission::query()->with([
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
        return Inertia::render('admin/analytics', [
            'stats' => [
                'total_users' => User::count(),
                'active_users' => User::where('status', 'active')->count(),
                'total_submissions' => ResultSubmission::count(),
                'verified_submissions' => ResultSubmission::where('status', 'verified')->count(),
                'pending_submissions' => ResultSubmission::where('status', 'pending')->count(),
                'total_elections' => Election::count(),
                'total_parties' => Party::where('is_active', true)->count(),
            ],
        ]);
    }

    public function settings(Request $request): Response
    {
        return Inertia::render('admin/settings', [
            'settings' => [
                'demo_mode' => (bool) config('transparency.demo_mode', false),
                'support_email' => config('transparency.support_email'),
            ],
        ]);
    }

    public function states(Request $request): Response
    {
        return Inertia::render('admin/states', [
            'states' => \App\Models\State::query()
                ->withCount('lgas')
                ->orderBy('name')
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'code' => $s->code,
                    'lgas_count' => $s->lgas_count,
                ]),
        ]);
    }

    public function lgas(Request $request): Response
    {
        return Inertia::render('admin/lgas', [
            'lgas' => \App\Models\Lga::query()
                ->with('state')
                ->withCount(['wards', 'pollingUnits'])
                ->orderBy('name')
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
        $query = ElectionCandidate::query()->with(['election', 'party']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('party_name', 'like', "%{$search}%");
            });
        }

        if ($request->filled('election_id')) {
            $query->where('election_id', $request->input('election_id'));
        }

        if ($request->filled('party_id')) {
            $query->where('party_id', $request->input('party_id'));
        }

        $candidates = $query->orderBy('full_name')->paginate(15)->through(fn ($c) => [
            'id' => $c->id,
            'full_name' => $c->full_name,
            'party_name' => $c->party?->name,
            'party_acronym' => $c->party?->acronym,
            'election_name' => $c->election?->name,
            'election_type' => $c->election?->type?->value,
            'state' => $c->state?->name,
            'gender' => $c->gender,
            'age' => $c->age,
            'occupation' => $c->occupation,
            'photo_path' => $c->photo_path,
            'is_incumbent' => $c->is_incumbent,
            'created_at' => $c->created_at?->toIso8601String(),
        ]);

        return Inertia::render('admin/candidates', [
            'candidates' => $candidates,
            'elections' => Election::query()->orderByDesc('election_date')->get(['id', 'name'])->all(),
            'parties' => Party::query()->orderBy('name')->get(['id', 'name', 'acronym'])->all(),
            'filters' => [
                'search' => $request->input('search', ''),
                'election_id' => $request->input('election_id', ''),
                'party_id' => $request->input('party_id', ''),
            ],
        ]);
    }

    public function geography(Request $request): Response
    {
        return Inertia::render('admin/geography', [
            'states' => \App\Models\State::query()
                ->withCount('lgas')
                ->orderBy('name')
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'code' => $s->code,
                    'lgas_count' => $s->lgas_count,
                ]),
            'lgas' => \App\Models\Lga::query()
                ->with('state')
                ->withCount(['wards', 'pollingUnits'])
                ->orderBy('name')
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

    public function ec8a(Request $request): Response
    {
        return Inertia::render('admin/ec8a', [
            'elections' => \App\Models\Election::query()
                ->orderByDesc('election_date')
                ->get(['id', 'name'])
                ->all(),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
        ]);
    }

    public function storeEc8a(Request $request)
    {
        $request->validate([
            'election_id' => 'required|exists:elections,id',
            'polling_unit_id' => 'required|exists:polling_units,id',
            'evidence_file' => 'required|file|max:10240',
        ]);

        $pollingUnit = \App\Models\PollingUnit::find($request->polling_unit_id);
        $ward = \App\Models\Ward::find($pollingUnit->ward_id);
        $lga = \App\Models\Lga::find($ward->lga_id);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'polling_unit',
            'ec8_type' => 'EC8A',
            'state_id' => $lga->state_id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $request->polling_unit_id,
            'file_path' => $request->file('evidence_file')->store('ec8a', 'public'),
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::log('ec8a_upload', [
            'form_id' => $form->id,
            'polling_unit_id' => $request->polling_unit_id,
        ]);

        return back()->with('success', 'EC8A Polling Unit Results uploaded successfully.');
    }

    public function ec8b(Request $request): Response
    {
        return Inertia::render('admin/ec8b', [
            'elections' => \App\Models\Election::query()
                ->orderByDesc('election_date')
                ->get(['id', 'name'])
                ->all(),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
            'lgas' => \App\Models\Lga::query()
                ->with('state')
                ->orderBy('name')
                ->get(['id', 'name', 'state_id'])
                ->all(),
        ]);
    }

    public function storeEc8b(Request $request)
    {
        $request->validate([
            'election_id' => 'required|exists:elections,id',
            'lga_id' => 'required|exists:lgas,id',
            'ward_id' => 'required|exists:wards,id',
            'total_polling_units' => 'required|integer|min:0',
            'polling_units_reported' => 'required|integer|min:0',
            'evidence_file' => 'required|file|max:10240',
        ]);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'ward',
            'ec8_type' => 'EC8B',
            'state_id' => \App\Models\Lga::find($request->lga_id)->state_id,
            'lga_id' => $request->lga_id,
            'ward_id' => $request->ward_id,
            'file_path' => $request->file('evidence_file')->store('ec8b', 'public'),
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::log('ec8b_upload', [
            'form_id' => $form->id,
            'lga_id' => $request->lga_id,
            'ward_id' => $request->ward_id,
        ]);

        return back()->with('success', 'EC8B Ward Summary uploaded successfully.');
    }

    public function ec8c(Request $request): Response
    {
        return Inertia::render('admin/ec8c', [
            'elections' => \App\Models\Election::query()
                ->orderByDesc('election_date')
                ->get(['id', 'name'])
                ->all(),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
        ]);
    }

    public function storeEc8c(Request $request)
    {
        $request->validate([
            'election_id' => 'required|exists:elections,id',
            'lga_id' => 'required|exists:lgas,id',
            'total_wards' => 'required|integer|min:0',
            'wards_reported' => 'required|integer|min:0',
            'evidence_file' => 'required|file|max:10240',
        ]);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'lga',
            'ec8_type' => 'EC8C',
            'state_id' => \App\Models\Lga::find($request->lga_id)->state_id,
            'lga_id' => $request->lga_id,
            'file_path' => $request->file('evidence_file')->store('ec8c', 'public'),
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::log('ec8c_upload', [
            'form_id' => $form->id,
            'lga_id' => $request->lga_id,
        ]);

        return back()->with('success', 'EC8C LGA Summary uploaded successfully.');
    }

    public function ec8d(Request $request): Response
    {
        return Inertia::render('admin/ec8d', [
            'elections' => \App\Models\Election::query()
                ->orderByDesc('election_date')
                ->get(['id', 'name'])
                ->all(),
            'states' => \App\Models\State::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->all(),
        ]);
    }

    public function storeEc8d(Request $request)
    {
        $request->validate([
            'election_id' => 'required|exists:elections,id',
            'state_id' => 'required|exists:states,id',
            'total_lgas' => 'required|integer|min:0',
            'lgas_reported' => 'required|integer|min:0',
            'evidence_file' => 'required|file|max:10240',
        ]);

        $form = \App\Models\CollationForm::create([
            'election_id' => $request->election_id,
            'level' => 'state',
            'ec8_type' => 'EC8D',
            'state_id' => $request->state_id,
            'file_path' => $request->file('evidence_file')->store('ec8d', 'public'),
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Support\AuditLogger::log('ec8d_upload', [
            'form_id' => $form->id,
            'state_id' => $request->state_id,
        ]);

        return back()->with('success', 'EC8D State Summary uploaded successfully.');
    }
}
