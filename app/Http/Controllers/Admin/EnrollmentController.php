<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CredentialChannel;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agent & officer enrollment console.
 *
 * Everything an agent needs to be operationally useful is captured here:
 * identity, contact, geography (state -> LGA -> ward -> polling unit),
 * emergency contact and credential delivery. Enrollment also wires the
 * supervisor chain so heads can see and reach everyone beneath them.
 */
class EnrollmentController extends Controller
{
    /**
     * Roles that are placed in the geography tree.
     */
    private const PLACED_ROLES = [
        UserRole::StateAdmin,
        UserRole::LgaAdmin,
        UserRole::SuperAgent,
        UserRole::Agent,
        UserRole::PartyAdmin,
    ];

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $scope = $actor->hierarchy();

        $query = User::query()->with(['state', 'lga', 'ward', 'pollingUnit', 'party', 'supervisor']);

        // Heads only ever see their own subtree.
        $scope->scopeUsers($query);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('staff_id', 'like', "%{$search}%");
            });
        }

        foreach (['role', 'state_id', 'lga_id', 'ward_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        if ($request->filled('enrollment_status')) {
            $query->where('enrollment_status', $request->input('enrollment_status'));
        }

        $users = $query->orderByDesc('created_at')->paginate(20)->through(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'full_name' => $u->fullName(),
            'initials' => $u->initials(),
            'email' => $u->email,
            'phone' => $u->phone,
            'whatsapp_phone' => $u->whatsapp_phone,
            'role' => $u->role?->value,
            'role_label' => $u->role?->label(),
            'status' => $u->status?->value,
            'status_label' => $u->status?->label(),
            'enrollment_status' => $u->enrollment_status?->value,
            'enrollment_status_label' => $u->enrollment_status?->label(),
            'staff_id' => $u->staff_id,
            'designation' => $u->designation,
            'state' => $u->state?->only(['id', 'name']),
            'lga' => $u->lga?->only(['id', 'name']),
            'ward' => $u->ward?->only(['id', 'name']),
            'polling_unit' => $u->pollingUnit?->only(['id', 'name']),
            'supervisor' => $u->supervisor?->only(['id', 'name']),
            'party' => $u->party?->only(['name', 'acronym']),
            'created_at' => $u->created_at?->toIso8601String(),
        ]);

        return Inertia::render('admin/enrollment', [
            'users' => $users,
            'roles' => collect(UserRole::cases())->map(fn (UserRole $r) => [
                'value' => $r->value,
                'label' => $r->label(),
                'placed' => in_array($r, self::PLACED_ROLES, true),
            ])->values()->all(),
            'enrollmentStatuses' => collect(EnrollmentStatus::cases())->map(fn ($s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values()->all(),
            'credentialChannels' => collect(CredentialChannel::cases())->map(fn ($c) => [
                'value' => $c->value,
                'label' => $c->label(),
            ])->values()->all(),
            'geography' => $this->geography(),
            'filters' => [
                'search' => $request->input('search', ''),
                'role' => $request->input('role', ''),
                'state_id' => $request->input('state_id', ''),
                'lga_id' => $request->input('lga_id', ''),
                'ward_id' => $request->input('ward_id', ''),
                'enrollment_status' => $request->input('enrollment_status', ''),
            ],
            'scopeLabel' => $scope->label(),
            'canManage' => $actor->hasAnyPermission(['users.manage', 'users.team.manage']),
        ]);
    }

    /**
     * Lightweight geography endpoint for cascading selects.
     */
    public function geographyData(Request $request): JsonResponse
    {
        $level = $request->input('level');
        $parent = $request->integer('parent_id');

        $rows = match ($level) {
            'states' => State::query()->orderBy('name')->get(['id', 'name']),
            'lgas' => Lga::query()->where('state_id', $parent)->orderBy('name')->get(['id', 'name']),
            'wards' => Ward::query()->where('lga_id', $parent)->orderBy('name')->get(['id', 'name']),
            'polling_units' => PollingUnit::query()->where('ward_id', $parent)->orderBy('name')->get(['id', 'name']),
            default => collect(),
        };

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateEnrollment($request);

        abort_if(
            ! $request->user()->hasAnyPermission(['users.users.manage', 'users.manage', 'users.team.manage']),
            403,
            'Not allowed.',
        );

        // A scoped team manager (state/LGA/ward head) may only enroll people
        // inside their own placement subtree.
        $actor = $request->user();
        if (! $actor->hierarchy()->isNational()) {
            $scope = $actor->hierarchy();
            $outside = false;
            $outside = $outside || ($actor->state_id !== null && ! empty($validated['state_id']) && (int) $validated['state_id'] !== (int) $actor->state_id);
            $outside = $outside || ($actor->lga_id !== null && ! empty($validated['lga_id']) && (int) $validated['lga_id'] !== (int) $actor->lga_id);
            $outside = $outside || ($actor->ward_id !== null && ! empty($validated['ward_id']) && (int) $validated['ward_id'] !== (int) $actor->ward_id);
            $outside = $outside || ($actor->state_id !== null && empty($validated['state_id']) && ! empty($validated['lga_id']));
            $outside = $outside || ($actor->lga_id !== null && empty($validated['lga_id']) && ! empty($validated['ward_id']));

            abort_if($outside, 422, 'This placement is outside your area of responsibility.');
        }

        // A scoped manager may only wire supervisors from inside their own
        // area, so the command chain can never point across states.
        if (! empty($validated['supervisor_id']) && ! $actor->hierarchy()->isNational()) {
            $supervisor = User::query()->find($validated['supervisor_id']);
            if ($supervisor === null || ! $actor->hierarchy()->canSee($supervisor)) {
                throw ValidationException::withMessages([
                    'supervisor_id' => 'This supervisor is outside your area of responsibility.',
                ]);
            }
        }

        $password = $validated['password'] ?? Str::password(10, symbols: false);

        $user = DB::transaction(function () use ($validated, $password, $request) {
            $user = User::create([
                ...$this->normalise($validated),
                'password' => Hash::make($password),
                'status' => UserStatus::Active,
                'enrollment_status' => EnrollmentStatus::tryFrom($validated['enrollment_status'] ?? '')
                    ?? EnrollmentStatus::Active,
                'enrolled_by' => $request->user()->id,
                'enrolled_at' => now(),
                'invited_at' => now(),
            ]);

            $user->forceFill([
                'supervisor_id' => $validated['supervisor_id']
                    ?? $this->resolveSupervisor($user)?->id,
            ])->save();

            return $user;
        });

        AuditLogger::record(
            'admin.user_enrolled',
            $user,
            null,
            [
                'name' => $user->name,
                'role' => $user->role?->value,
                'scope' => $user->scopeLabel(),
            ],
            $request->user()->id,
        );

        return back()->with(
            'success',
            "{$user->fullName()} enrolled. Temporary password: {$password}",
        );
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);

        $validated = $this->validateEnrollment($request, $user);

        $actor = $request->user();
        if (! empty($validated['supervisor_id']) && ! $actor->hierarchy()->isNational()) {
            $supervisor = User::query()->find($validated['supervisor_id']);
            if ($supervisor === null || ! $actor->hierarchy()->canSee($supervisor)) {
                throw ValidationException::withMessages([
                    'supervisor_id' => 'This supervisor is outside your area of responsibility.',
                ]);
            }
        }

        $user->update($this->normalise($validated));

        // Keep the command chain wired to the (possibly new) placement when
        // no explicit supervisor was submitted with the update.
        if (empty($validated['supervisor_id'])) {
            $user->forceFill([
                'supervisor_id' => $this->resolveSupervisor($user->fresh())?->id,
            ])->save();
        }

        AuditLogger::record(
            'admin.user_enrollment_updated',
            $user,
            null,
            ['name' => $user->name, 'role' => $user->role?->value],
            $request->user()->id,
        );

        return back()->with('success', "{$user->fullName()} updated.");
    }

    /**
     * Resend credentials / regenerate a temporary password.
     */
    public function reissueCredentials(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);

        $password = Str::password(10, symbols: false);

        $user->forceFill([
            'password' => Hash::make($password),
            'invited_at' => now(),
            'enrollment_status' => EnrollmentStatus::Invited,
        ])->save();

        AuditLogger::record(
            'admin.user_credentials_reissued',
            $user,
            null,
            ['channel' => $user->credential_channel?->value],
            $request->user()->id,
        );

        return back()->with(
            'success',
            "Credentials reissued for {$user->fullName()}. Temporary password: {$password}",
        );
    }

    /**
     * Suspend / reactivate an account.
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);

        abort_if($user->id === $request->user()->id, 422, 'You cannot change your own status.');

        $user->update([
            'status' => $user->status === UserStatus::Active ? UserStatus::Suspended : UserStatus::Active,
        ]);

        AuditLogger::record(
            'admin.user_status_changed',
            $user,
            null,
            ['status' => $user->status->value],
            $request->user()->id,
        );

        return back()->with('success', "{$user->fullName()} is now {$user->status->label()}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);

        abort_if($user->id === $request->user()->id, 422, 'You cannot delete your own account.');

        $name = $user->fullName();
        $user->delete();

        AuditLogger::record('admin.user_deleted', null, ['name' => $name], null, $request->user()->id);

        return back()->with('success', "{$name} removed.");
    }

    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    private function validateEnrollment(Request $request, ?User $user = null): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'surname' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['required', 'string', 'max:32'],
            'alternate_phone' => ['nullable', 'string', 'max:32'],
            'whatsapp_phone' => ['nullable', 'string', 'max:32'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'nin' => ['nullable', 'digits:11'],
            'pvc_number' => ['nullable', 'string', 'max:32'],
            'staff_id' => ['nullable', 'string', 'max:32', Rule::unique('users', 'staff_id')->ignore($user?->id)],
            'designation' => ['nullable', 'string', 'max:80'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:96'],
            'address_state' => ['nullable', 'string', 'max:64'],
            'postal_code' => ['nullable', 'string', 'max:16'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:32'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:48'],
            'role' => ['required', Rule::in(array_map(fn ($r) => $r->value, UserRole::cases()))],
            'state_id' => ['nullable', 'exists:states,id'],
            'lga_id' => ['nullable', 'exists:lgas,id'],
            'ward_id' => ['nullable', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'exists:polling_units,id'],
            'supervisor_id' => ['nullable', 'exists:users,id'],
            'party_id' => ['nullable', 'exists:parties,id'],
            'credential_channel' => ['nullable', Rule::in(array_map(fn ($c) => $c->value, CredentialChannel::cases()))],
            'enrollment_status' => ['nullable', Rule::in(array_map(fn ($s) => $s->value, EnrollmentStatus::cases()))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        // Complete the placement chain upward: a chosen polling unit/ward/
        // LGA always fills its missing parents, so every placed account
        // carries the full state -> LGA -> ward -> polling unit chain the
        // scoping helpers rely on (conflicting parents are still rejected
        // by assertPlacementChain below).
        if (! empty($validated['polling_unit_id'])) {
            $unit = PollingUnit::query()->with('ward.lga')->find($validated['polling_unit_id']);
            if ($unit !== null) {
                if (empty($validated['ward_id'])) {
                    $validated['ward_id'] = $unit->ward_id;
                }
                if (empty($validated['lga_id'])) {
                    $validated['lga_id'] = $unit->ward?->lga_id;
                }
                if (empty($validated['state_id'])) {
                    $validated['state_id'] = $unit->ward?->lga?->state_id;
                }
            }
        }
        if (! empty($validated['ward_id'])) {
            $ward = Ward::query()->with('lga')->find($validated['ward_id']);
            if ($ward !== null) {
                if (empty($validated['lga_id'])) {
                    $validated['lga_id'] = $ward->lga_id;
                }
                if (empty($validated['state_id'])) {
                    $validated['state_id'] = $ward->lga?->state_id;
                }
            }
        }
        if (! empty($validated['lga_id']) && empty($validated['state_id'])) {
            $validated['state_id'] = Lga::query()->whereKey($validated['lga_id'])->value('state_id');
        }

        // Field agents are assigned to exactly one level at profile creation,
        // so nobody can file results or collation forms outside their area.
        $requiredPlacement = match ($validated['role']) {
            UserRole::Agent->value => ['polling_unit_id', 'a polling unit'],
            UserRole::SuperAgent->value => ['ward_id', 'a ward'],
            UserRole::LgaAdmin->value => ['lga_id', 'an LGA'],
            UserRole::StateAdmin->value, UserRole::PartyAdmin->value => ['state_id', 'a state'],
            default => null,
        };

        if ($requiredPlacement !== null && empty($validated[$requiredPlacement[0]])) {
            throw ValidationException::withMessages([
                $requiredPlacement[0] => "A {$requiredPlacement[1]} assignment is required for this role so the agent can only work in their assigned area.",
            ]);
        }

        // Tamper-proofing: a chosen child geography must actually belong to
        // the chosen parent. The cascading UI prevents this in the browser,
        // but a crafted POST must not be able to bind a mismatched chain.
        $this->assertPlacementChain($validated);

        return $validated;
    }

    /**
     * Reject placement chains where a child geography does not belong to
     * the selected parent (e.g. an LGA from a different state).
     *
     * @param  array<string, mixed>  $validated
     */
    private function assertPlacementChain(array $validated): void
    {
        $errors = [];

        if (! empty($validated['state_id']) && ! empty($validated['lga_id'])) {
            $lga = Lga::query()->find($validated['lga_id']);
            if ($lga !== null && (int) $lga->state_id !== (int) $validated['state_id']) {
                $errors['lga_id'] = 'The selected LGA does not belong to the selected state.';
            }
        }

        if (! empty($validated['lga_id']) && ! empty($validated['ward_id'])) {
            $ward = Ward::query()->find($validated['ward_id']);
            if ($ward !== null && (int) $ward->lga_id !== (int) $validated['lga_id']) {
                $errors['ward_id'] = 'The selected ward does not belong to the selected LGA.';
            }
        }

        if (! empty($validated['ward_id']) && ! empty($validated['polling_unit_id'])) {
            $unit = PollingUnit::query()->find($validated['polling_unit_id']);
            if ($unit !== null && (int) $unit->ward_id !== (int) $validated['ward_id']) {
                $errors['polling_unit_id'] = 'The selected polling unit does not belong to the selected ward.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Derive `name` from the parts and null out empty strings.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalise(array $validated): array
    {
        $validated['name'] = trim(implode(' ', array_filter([
            $validated['first_name'] ?? null,
            $validated['middle_name'] ?? null,
            $validated['surname'] ?? null,
        ])));

        foreach ($validated as $key => $value) {
            if ($value === '') {
                $validated[$key] = null;
            }
        }

        return $validated;
    }

    /**
     * Auto-wire the supervisor chain from the geography placement.
     */
    private function resolveSupervisor(User $user): ?User
    {
        $role = $user->role?->value;

        return match ($role) {
            UserRole::Agent->value => User::query()
                ->where('role', UserRole::SuperAgent->value)
                ->where('ward_id', $user->ward_id)
                ->first(),
            UserRole::SuperAgent->value => User::query()
                ->where('role', UserRole::LgaAdmin->value)
                ->where('lga_id', $user->lga_id)
                ->first(),
            UserRole::LgaAdmin->value => User::query()
                ->where('role', UserRole::StateAdmin->value)
                ->where('state_id', $user->state_id)
                ->first(),
            default => null,
        };
    }

    private function ensureCanManage(Request $request, User $target): void
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasAnyPermission(['users.users.manage', 'users.manage', 'users.team.manage']),
            403,
            'Not allowed.',
        );

        abort_if(
            ! $actor->hierarchy()->canManage($target),
            403,
            'This account is outside your area of responsibility.',
        );
    }

    /**
     * Geography payload — filtered by the actor's own scope so a state admin
     * cannot enroll somebody into another state.
     *
     * @return array<string, mixed>
     */
    private function geography(): array
    {
        $actor = request()->user();
        $scope = $actor->hierarchy();

        $states = State::query()
            ->when(! $scope->isNational() && $actor->state_id, fn ($q) => $q->where('id', $actor->state_id))
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'states' => $states,
            'lgas' => Lga::query()
                ->when(! $scope->isNational() && $actor->state_id, fn ($q) => $q->where('state_id', $actor->state_id))
                ->when(! $scope->isNational() && $actor->lga_id, fn ($q) => $q->where('id', $actor->lga_id))
                ->orderBy('name')
                ->get(['id', 'name', 'state_id']),
            'wards' => Ward::query()
                ->when(! $scope->isNational() && $actor->state_id, fn ($q) => $q->whereHas('lga', fn ($l) => $l->where('state_id', $actor->state_id)))
                ->when(! $scope->isNational() && $actor->lga_id, fn ($q) => $q->where('lga_id', $actor->lga_id))
                ->when(! $scope->isNational() && $actor->ward_id, fn ($q) => $q->where('id', $actor->ward_id))
                ->orderBy('name')
                ->limit(2000)
                ->get(['id', 'name', 'lga_id']),
            'supervisors' => $scope->scopeUsers(User::query()
                ->whereIn('role', [
                    UserRole::Admin->value,
                    UserRole::StateAdmin->value,
                    UserRole::LgaAdmin->value,
                    UserRole::SuperAgent->value,
                ])
                ->whereKeyNot($actor->id))
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'role']),
        ];
    }
}
