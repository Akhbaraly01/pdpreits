<?php

namespace App\Http\Controllers\Assignment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assignment\StoreAgentAssignmentRequest;
use App\Http\Requests\Assignment\UpdateAgentAssignmentRequest;
use App\Models\AgentAssignment;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentAssignmentController extends Controller
{
    public function index(Request $request): Response
    {
        $query = AgentAssignment::query()
            ->with(['user', 'election', 'state', 'lga', 'ward', 'pollingUnit'])
            ->latest('created_at');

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
        if (! $user?->canManageUsers()) {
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
}
