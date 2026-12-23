<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveMember
{
    public function handle(Workspace $workspace, User $member, ?User $actor): void
    {
        $role = $workspace->roleOf($member);

        if ($role === null) {
            return;
        }

        if ($role === WorkspaceRole::Owner && $workspace->ownerCount() <= 1) {
            throw ValidationException::withMessages(['member' => __('workspaces.members.last_owner')]);
        }

        $workspace->members()->detach($member->id);
        // Nothing more from this workspace (D-107).
        NotificationPreference::query()->where('workspace_id', $workspace->id)->where('user_id', $member->id)->delete();
        DB::table('affair_followers')->where('workspace_id', $workspace->id)->where('user_id', $member->id)->delete();
        // Kreise belong to the workspace: leaving it ends them too (D-102).
        foreach ($workspace->circles()->get() as $circle) {
            $circle->members()->detach($member->id);
        }

        if ($member->current_workspace_id === $workspace->id) {
            $member->forceFill(['current_workspace_id' => null])->save();
        }

        $left = $actor !== null && $actor->is($member);

        Audit::log($left ? 'workspace.member_left' : 'workspace.member_removed', $workspace, [
            'user_id' => $member->id,
            'role' => $role->value,
        ], $actor);
    }
}
