<?php

namespace App\Http\Controllers\Workspaces;

use App\Actions\Workspaces\CopyInvitationLink;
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

        $invitation = $invite->handle($workspace, $user, $validated['email'], WorkspaceRole::from($validated['role']));

        // The page offers to copy the link, in case the e-mail doesn't arrive (D-092).
        Inertia::flash('invitationSent', self::item($invitation));

        return back();
    }

    /**
     * A new copied link for an open invitation, shown once.
     */
    public function link(Request $request, Workspace $workspace, WorkspaceInvitation $invitation, CopyInvitationLink $copy): RedirectResponse
    {
        Gate::authorize('copyLink', $invitation);

        /** @var User $user */
        $user = $request->user();

        Inertia::flash('invitationLink', [...self::item($invitation), 'url' => $copy->handle($invitation, $user)]);

        return back();
    }

    /**
     * @return array{id: string, email: string, role: string, expiresAt: string}
     */
    private static function item(WorkspaceInvitation $invitation): array
    {
        return [
            'id' => $invitation->id,
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'expiresAt' => $invitation->expires_at->toIso8601String(),
        ];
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
