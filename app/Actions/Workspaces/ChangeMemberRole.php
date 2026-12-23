<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Validation\ValidationException;

class ChangeMemberRole
{
    public function handle(Workspace $workspace, User $member, WorkspaceRole $role, ?User $actor): void
    {
        $current = $workspace->roleOf($member);

        if ($current === null || $current === $role) {
            return;
        }

        if ($current === WorkspaceRole::Owner && $workspace->ownerCount() <= 1) {
            throw ValidationException::withMessages(['role' => __('workspaces.members.last_owner')]);
        }

        // Owners must have a confirmed address (D-092).
        if ($role === WorkspaceRole::Owner && ! $member->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['role' => __('workspaces.members.owner_needs_verified_email')]);
        }

        $workspace->members()->updateExistingPivot($member->id, ['role' => $role->value]);

        Audit::log('workspace.member_role_changed', $workspace, [
            'user_id' => $member->id,
            'old' => $current->value,
            'new' => $role->value,
        ], $actor);
    }
}
