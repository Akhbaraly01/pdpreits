<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\ResultSubmission;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Hierarchy console: "who is under me", "who is my head", and the
 * geographic roll-up that each level needs to supervise its subtree.
 */
class HierarchyController extends Controller
{
    /**
     * The command chain for the signed-in user:
     * their head above, their direct reports below.
     */
    public function chain(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $user->hierarchy();

        $head = $scope->parentHead();

        $reports = $scope->reports()->map(function (User $u) use ($scope) {
            $showContact = $scope->canViewContactsOf($u);

            return [
                'id' => $u->id,
                'name' => $u->fullName(),
                'initials' => $u->initials(),
                'role' => $u->role?->value,
                'role_label' => $u->role?->label(),
                'phone' => $showContact ? $u->phone : null,
                'whatsapp_phone' => $showContact ? $u->whatsapp_phone : null,
                'email' => $showContact ? $u->email : null,
                'scope' => $u->scopeLabel(),
            ];
        })->values()->all();

        return response()->json([
            'scope' => [
                'level' => $scope->level(),
                'label' => $scope->label(),
                'is_national' => $scope->isNational(),
            ],
            'head' => $head,
            'reports' => $reports,
            'counts' => $this->counts($user),
        ]);
    }

    /**
     * Roll-up tree for the user's subtree (states -> lgas -> wards).
     */
    public function tree(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $user->hierarchy();

        // Fail closed: an unplaced, non-national account (e.g. a viewer with
        // no assignment) sees no geography heads or their contact details.
        if (! $scope->isNational() && $user->state_id === null && $user->lga_id === null
            && $user->ward_id === null && $user->polling_unit_id === null) {
            return response()->json(['states' => [], 'lgas' => [], 'wards' => []]);
        }

        $states = State::query()
            ->when(! $scope->isNational() && $user->state_id, fn ($q) => $q->where('id', $user->state_id))
            ->withCount('lgas')
            ->orderBy('name')
            ->get()
            ->map(fn (State $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'code' => $s->code,
                'lgas_count' => $s->lgas_count,
                'head' => $this->headFor('state', $s->id),
            ]);

        $lgas = Lga::query()
            ->when(! $scope->isNational() && $user->state_id, fn ($q) => $q->where('state_id', $user->state_id))
            ->when(! $scope->isNational() && $user->lga_id, fn ($q) => $q->where('id', $user->lga_id))
            ->withCount('wards')
            ->orderBy('name')
            ->limit(200)
            ->get()
            ->map(fn (Lga $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'code' => $l->code,
                'state_id' => $l->state_id,
                'wards_count' => $l->wards_count,
                'head' => $this->headFor('lga', $l->id),
            ]);

        $wards = Ward::query()
            ->when(! $scope->isNational() && $user->state_id, fn ($q) => $q->whereHas('lga', fn ($l) => $l->where('state_id', $user->state_id)))
            ->when(! $scope->isNational() && $user->lga_id, fn ($q) => $q->where('lga_id', $user->lga_id))
            ->when(! $scope->isNational() && $user->ward_id, fn ($q) => $q->where('id', $user->ward_id))
            ->withCount('pollingUnits')
            ->orderBy('name')
            ->limit(500)
            ->get()
            ->map(fn (Ward $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'code' => $w->code,
                'lga_id' => $w->lga_id,
                'polling_units_count' => $w->polling_units_count,
                'head' => $this->headFor('ward', $w->id),
            ]);

        return response()->json([
            'states' => $states,
            'lgas' => $lgas,
            'wards' => $wards,
        ]);
    }

    /**
     * Every submission the user is entitled to see, including ones hidden
     * from the public site. Heads review down the chain for correctness.
     */
    public function oversight(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $user->hierarchy();

        $query = ResultSubmission::query()
            ->with(['election', 'pollingUnit.ward.lga.state', 'submitter', 'results.party']);

        // Scope submissions by the polling unit's geography.
        if (! $scope->isNational()) {
            $query->whereHas('pollingUnit.ward.lga', function ($q) use ($user) {
                if ($user->state_id !== null) {
                    $q->where('state_id', $user->state_id);
                }
                if ($user->lga_id !== null) {
                    $q->where('id', $user->lga_id);
                }
            });

            if ($user->ward_id !== null) {
                $query->whereHas('pollingUnit', fn ($q) => $q->where('ward_id', $user->ward_id));
            }

            if ($user->polling_unit_id !== null) {
                $query->where('polling_unit_id', $user->polling_unit_id);
            }
        }

        $rows = $query->orderByDesc('created_at')->limit(50)->get()->map(fn (ResultSubmission $s) => [
            'id' => $s->id,
            'reference' => $s->reference,
            'status' => $s->status->value,
            'status_label' => $s->status->label(),
            'election' => $s->election?->name,
            'polling_unit' => $s->pollingUnit?->name,
            'polling_unit_code' => $s->pollingUnit?->code,
            'ward' => $s->pollingUnit?->ward?->name,
            'lga' => $s->pollingUnit?->ward?->lga?->name,
            'state' => $s->pollingUnit?->ward?->lga?->state?->name,
            'submitter' => $s->submitter?->fullName(),
            'submitter_phone' => $s->submitter !== null && $scope->canViewContactsOf($s->submitter)
                ? $s->submitter->phone
                : null,
            'total_valid_votes' => $s->total_valid_votes,
            'rejected_votes' => $s->rejected_votes,
            'is_demo' => $s->is_demo,
            'created_at' => $s->created_at?->toIso8601String(),
        ]);

        return response()->json(['data' => $rows]);
    }

    /**
     * Polling-unit drill-down for one ward, with the officer heading each unit.
     */
    public function directory(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $user->hierarchy();

        $ward = Ward::query()->with('lga')->findOrFail((int) $request->query('ward_id'));

        if (! $scope->isNational()) {
            if ($user->state_id === null && $user->lga_id === null
                && $user->ward_id === null && $user->polling_unit_id === null) {
                abort(403, 'This ward is outside your assigned area.');
            }
            if ($user->state_id !== null && $ward->lga?->state_id !== $user->state_id) {
                abort(403, 'This ward is outside your state.');
            }
            if ($user->lga_id !== null && $ward->lga_id !== $user->lga_id) {
                abort(403, 'This ward is outside your LGA.');
            }
            if ($user->ward_id !== null && $ward->id !== $user->ward_id) {
                abort(403, 'This ward is outside your ward.');
            }
        }

        $pollingUnits = PollingUnit::query()
            ->where('ward_id', $ward->id)
            ->orderBy('name')
            ->limit(500)
            ->get()
            ->map(fn (PollingUnit $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'head' => $this->headFor('polling_unit', $p->id),
            ]);

        return response()->json([
            'ward' => [
                'id' => $ward->id,
                'name' => $ward->name,
                'code' => $ward->code,
                'lga' => $ward->lga?->name,
                'state' => $ward->lga?->state?->name,
            ],
            'polling_units' => $pollingUnits,
        ]);
    }

    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, int>
     */
    private function counts(User $user): array
    {
        $scope = $user->hierarchy();

        $base = User::query();
        $scope->scopeUsers($base);

        return [
            'people' => (clone $base)->where('id', '!=', $user->id)->count(),
            'agents' => (clone $base)->where('role', UserRole::Agent->value)->count(),
            'super_agents' => (clone $base)->where('role', UserRole::SuperAgent->value)->count(),
            'lga_admins' => (clone $base)->where('role', UserRole::LgaAdmin->value)->count(),
            'state_admins' => (clone $base)->where('role', UserRole::StateAdmin->value)->count(),
            'wards' => $user->lga_id
                ? Ward::where('lga_id', $user->lga_id)->count()
                : ($user->state_id
                    ? Ward::whereHas('lga', fn ($q) => $q->where('state_id', $user->state_id))->count()
                    : Ward::count()),
            'polling_units' => $user->ward_id
                ? PollingUnit::where('ward_id', $user->ward_id)->count()
                : ($user->lga_id
                    ? PollingUnit::whereHas('ward', fn ($q) => $q->where('lga_id', $user->lga_id))->count()
                    : PollingUnit::count()),
        ];
    }

    /**
     * The officer responsible for a geographic unit.
     *
     * @return array{name: string, phone: string|null, email: string|null}|null
     */
    private function headFor(string $level, int $id): ?array
    {
        $role = match ($level) {
            'state' => UserRole::StateAdmin,
            'lga' => UserRole::LgaAdmin,
            'ward' => UserRole::SuperAgent,
            'polling_unit' => UserRole::Agent,
            default => null,
        };

        if ($role === null) {
            return null;
        }

        $column = match ($level) {
            'state' => 'state_id',
            'lga' => 'lga_id',
            'ward' => 'ward_id',
            'polling_unit' => 'polling_unit_id',
            default => null,
        };

        $head = User::query()
            ->where('role', $role->value)
            ->where($column, $id)
            ->where('status', 'active')
            ->first();

        if ($head === null) {
            return null;
        }

        $requestUser = request()->user();
        $showContact = $requestUser === null
            || $requestUser->hierarchy()->canViewContactsOf($head);

        return [
            'name' => $head->fullName(),
            'phone' => $showContact ? $head->phone : null,
            'email' => $showContact ? $head->email : null,
        ];
    }
}
