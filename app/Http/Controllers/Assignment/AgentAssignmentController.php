<?php

namespace App\Http\Controllers\Assignment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assignment\StoreAgentAssignmentRequest;
use App\Http\Requests\Assignment\UpdateAgentAssignmentRequest;
use App\Models\AgentAssignment;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AgentAssignmentController extends Controller
{
    public function index(Request $request): Response
    {
        $query = AgentAssignment::query()
            ->with(['user', 'election', 'state', 'lga', 'ward', 'pollingUnit'])
            ->latest('created_at');

        // Scoped officers only ever see assignments for people under them.
        $actor = $request->user();
        if ($actor !== null && ! $actor->hierarchy()->isNational()) {
            $visibleUserIds = $actor->hierarchy()->scopeUsers(User::query())->select('id');
            $query->whereIn('user_id', $visibleUserIds);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('assignment_type')) {
            $query->where('assignment_type', $request->query('assignment_type'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->query('user_id'));
        }

        $assignments = $query->paginate(15)->through(fn ($a) => [
            'id' => $a->id,
            'user' => $a->user?->only(['name', 'email', 'role']),
            'election' => $a->election?->name,
            'state' => $a->state?->name,
            'lga' => $a->lga?->name,
            'ward' => $a->ward?->name,
            'polling_unit' => $a->pollingUnit?->name,
            'assignment_type' => $a->assignment_type->value,
            'assignment_type_label' => $a->assignment_type->label(),
            'status' => $a->status->value,
            'status_label' => $a->status->label(),
            'notes' => $a->notes,
            'assigned_at' => $a->assigned_at?->toIso8601String(),
            'completed_at' => $a->completed_at?->toIso8601String(),
        ]);

        return Inertia::render('admin/agent-assignments', [
            'assignments' => $assignments,
            'statuses' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'inactive', 'label' => 'Inactive'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'suspended', 'label' => 'Suspended'],
            ],
            'assignmentTypes' => [
                ['value' => 'polling_unit', 'label' => 'Polling Unit Agent'],
                ['value' => 'ward', 'label' => 'Ward Agent'],
                ['value' => 'lga', 'label' => 'LGA Agent'],
                ['value' => 'state', 'label' => 'State Agent'],
            ],
            'filters' => [
                'status' => $request->query('status', ''),
                'assignment_type' => $request->query('assignment_type', ''),
                'user_id' => $request->query('user_id', ''),
            ],
        ]);
    }

    public function store(StoreAgentAssignmentRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $this->assertAssignmentInScope($request, $validated);

        $assignment = AgentAssignment::create([
            'user_id' => $validated['user_id'],
            'election_id' => $validated['election_id'],
            'state_id' => $validated['state_id'] ?? null,
            'lga_id' => $validated['lga_id'] ?? null,
            'ward_id' => $validated['ward_id'] ?? null,
            'polling_unit_id' => $validated['polling_unit_id'] ?? null,
            'assignment_type' => $validated['assignment_type'],
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'assigned_at' => now(),
        ]);

        AuditLogger::record(
            'agent_assignment.created',
            $assignment,
            null,
            [
                'user_id' => $assignment->user_id,
                'election_id' => $assignment->election_id,
                'assignment_type' => $assignment->assignment_type->value,
                'status' => $assignment->status->value,
            ],
            $request->user()->id,
        );

        return redirect()
            ->route('admin.agent-assignments')
            ->with('success', 'Agent assignment created successfully.');
    }

    public function update(UpdateAgentAssignmentRequest $request, AgentAssignment $assignment): RedirectResponse
    {
        $this->assertAssignmentUserInScope($request, $assignment);

        $validated = $request->validated();

        $oldValues = [
            'status' => $assignment->status->value,
            'notes' => $assignment->notes,
        ];

        $assignment->update([
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'completed_at' => $validated['status'] === 'completed' ? now() : null,
        ]);

        AuditLogger::record(
            'agent_assignment.updated',
            $assignment,
            $oldValues,
            [
                'status' => $assignment->status->value,
                'notes' => $assignment->notes,
            ],
            $request->user()->id,
        );

        return redirect()
            ->route('admin.agent-assignments')
            ->with('success', 'Agent assignment updated successfully.');
    }

    public function destroy(AgentAssignment $assignment, Request $request): RedirectResponse
    {
        $user = $request->user();
        $mayDelete = $user !== null && ($user->canManageUsers()
            || ($assignment->user !== null && $user->hierarchy()->canManage($assignment->user)));
        if (! $mayDelete) {
            return back()->with('error', 'You do not have permission to delete this assignment.');
        }

        $assignmentName = $assignment->assignment_type->value.' - '.$assignment->user?->name;
        $assignment->delete();

        AuditLogger::record(
            'agent_assignment.deleted',
            null,
            ['assignment_type' => $assignment->assignment_type->value, 'user_id' => $assignment->user_id],
            null,
            $request->user()->id,
        );

        return redirect()
            ->route('admin.agent-assignments')
            ->with('success', "Agent assignment {$assignmentName} deleted successfully.");
    }

    /**
     * A scoped officer may only assign people inside their own placement:
     * the agent must be visible to them and the assignment geography must
     * sit inside their state/LGA/ward. National officers are unrestricted.
     *
     * @param  array<string, mixed>  $validated
     */
    private function assertAssignmentInScope(Request $request, array $validated): void
    {
        $actor = $request->user();
        if ($actor === null || $actor->hierarchy()->isNational()) {
            return;
        }

        $errors = [];

        $target = isset($validated['user_id']) ? User::query()->find($validated['user_id']) : null;
        if ($target !== null && ! $actor->hierarchy()->canSee($target)) {
            $errors['user_id'] = 'This agent is outside your area of responsibility.';
        }

        if ($actor->state_id !== null && ! empty($validated['state_id']) && (int) $validated['state_id'] !== (int) $actor->state_id) {
            $errors['state_id'] = 'This assignment is outside your state.';
        }
        if ($actor->lga_id !== null && ! empty($validated['lga_id']) && (int) $validated['lga_id'] !== (int) $actor->lga_id) {
            $errors['lga_id'] = 'This assignment is outside your LGA.';
        }
        if ($actor->ward_id !== null && ! empty($validated['ward_id']) && (int) $validated['ward_id'] !== (int) $actor->ward_id) {
            $errors['ward_id'] = 'This assignment is outside your ward.';
        }
        if ($actor->state_id !== null && empty($validated['state_id']) && ! empty($validated['lga_id'])) {
            $errors['state_id'] = 'Select your state for this assignment.';
        }
        if ($actor->lga_id !== null && empty($validated['lga_id']) && ! empty($validated['ward_id'])) {
            $errors['lga_id'] = 'Select your LGA for this assignment.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertAssignmentUserInScope(Request $request, AgentAssignment $assignment): void
    {
        $actor = $request->user();
        if ($actor === null || $actor->hierarchy()->isNational() || $assignment->user === null) {
            return;
        }

        abort_unless(
            $actor->hierarchy()->canSee($assignment->user),
            403,
            'This assignment is outside your area of responsibility.',
        );
    }
}
