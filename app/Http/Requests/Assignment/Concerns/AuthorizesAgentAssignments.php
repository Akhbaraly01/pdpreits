<?php

namespace App\Http\Requests\Assignment\Concerns;

use App\Enums\Permission;
use App\Enums\UserRole;

/**
 * Who may create or update agent assignments: user managers, holders of
 * the agent-assignments manage permission, and the scoped state/LGA/
 * situation-room officers the admin route group admits. Placement scope
 * is enforced separately in AgentAssignmentController.
 */
trait AuthorizesAgentAssignments
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->canManageUsers()
            || $user->hasPermission(Permission::AgentAssignmentsManage)
            || in_array($user->activeRole()?->value, [
                UserRole::StateAdmin->value,
                UserRole::LgaAdmin->value,
                UserRole::SituationRoomAdmin->value,
            ], true);
    }
}
