<?php

namespace App\Http\Controllers\Workspaces;

use App\Actions\Workspaces\ChangeMemberRole;
use App\Actions\Workspaces\RemoveMember;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceMemberController extends Controller
{
    public function index(Request $request, Workspace $workspace): Response
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();
        $role = $user->roleIn($workspace) ?? WorkspaceRole::Viewer;
        $canInvite = $user->can('inviteMembers', $workspace);

        $members = $workspace->members()
            ->with('organisation:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'organisation' => $member->organisation?->name,
                'role' => $member->membership->role->value,
                'joinedAt' => $member->membership->joined_at->toIso8601String(),
                'isSelf' => $member->is($user),
                // Joined through a copied link and not yet confirmed (D-092).
                'verified' => $member->hasVerifiedEmail(),
            ]);

        $invitations = $canInvite
            ? $workspace->invitations()->pending()->with('inviter:id,name')->latest()->get()
                ->map(fn (WorkspaceInvitation $invitation) => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'role' => $invitation->role->value,
                    'invitedBy' => $invitation->inviter?->name,
                    'expiresAt' => $invitation->expires_at->toIso8601String(),
                    'canCopyLink' => $invitation->role !== WorkspaceRole::Owner,
                ])
            : [];

        return Inertia::render('workspaces/Members', [
            'workspace' => ['name' => $workspace->name, 'slug' => $workspace->slug],
            'members' => $members,
            'invitations' => $invitations,
            'roles' => WorkspaceRole::options(),
            'assignableRoles' => array_map(fn (WorkspaceRole $r) => $r->value, $role->assignableRoles()),
            'can' => [
                'invite' => $canInvite,
                'manage' => $user->can('manageMembers', $workspace),
            ],
        ]);
    }

    public function update(Request $request, Workspace $workspace, User $member, ChangeMemberRole $change): RedirectResponse
    {
        Gate::authorize('manageMembers', $workspace);

        $validated = $request->validate([
            'role' => ['required', Rule::enum(WorkspaceRole::class)],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $change->handle($workspace, $member, WorkspaceRole::from($validated['role']), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.members.role_changed')]);

        return back();
    }

    /**
     * Owners remove members; every member may leave on their own.
     */
    public function destroy(Request $request, Workspace $workspace, User $member, RemoveMember $remove): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $leaving = $member->is($actor);

        if (! $leaving) {
            Gate::authorize('manageMembers', $workspace);
        }

        $remove->handle($workspace, $member, $actor);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __($leaving ? 'workspaces.members.left' : 'workspaces.members.removed'),
        ]);

        return $leaving ? to_route('dashboard') : back();
    }
}
