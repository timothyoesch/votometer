<?php

namespace App\Http\Controllers\Workspaces;

use App\Actions\Workspaces\InviteToWorkspace;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class WorkspaceInvitationController extends Controller
{
    public function store(Request $request, Workspace $workspace, InviteToWorkspace $invite): RedirectResponse
    {
        Gate::authorize('inviteMembers', $workspace);

        /** @var User $user */
        $user = $request->user();
        $assignable = $user->roleIn($workspace)?->assignableRoles() ?? [];

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(WorkspaceRole::class)->only($assignable)],
        ]);

        $invite->handle($workspace, $user, $validated['email'], WorkspaceRole::from($validated['role']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.invitations.sent')]);

        return back();
    }

    public function destroy(Workspace $workspace, WorkspaceInvitation $invitation): RedirectResponse
    {
        Gate::authorize('delete', $invitation);

        if ($invitation->isPending()) {
            $invitation->forceFill(['revoked_at' => now()])->save();
            Audit::log('workspace.invitation_revoked', $workspace, ['invitation_id' => $invitation->id, 'email' => $invitation->email]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.invitations.revoked')]);

        return back();
    }
}
