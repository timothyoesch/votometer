<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Joins the invited workspace. Through the e-mailed link this also proves the
 * address. Through a copied link it doesn't (D-092): an unverified account
 * can join one workspace that way, and never as owner.
 */
class AcceptInvitation
{
    public function handle(WorkspaceInvitation $invitation, User $user, bool $viaCopyLink = false): void
    {
        if (! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.invalid')]);
        }

        if (Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.wrong_account')]);
        }

        if ($viaCopyLink && ! $user->hasVerifiedEmail()
            && ($invitation->role === WorkspaceRole::Owner || $user->workspaces()->exists())) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.verify_first')]);
        }

        DB::transaction(function () use ($invitation, $user, $viaCopyLink): void {
            // Lock the row so two parallel requests can't both use the link.
            $locked = WorkspaceInvitation::query()->whereKey($invitation->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.invalid')]);
            }

            $workspace = $invitation->workspace;

            // Someone who is already a member keeps their current role.
            if (! $user->isMemberOf($workspace)) {
                $workspace->addMember($user, $invitation->role);
            }

            $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();
            $user->forceFill(['current_workspace_id' => $workspace->id])->save();

            // The e-mailed link reached the address.
            if (! $viaCopyLink && ! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }

            Audit::log('workspace.invitation_accepted', $workspace, [
                'invitation_id' => $invitation->id,
                'role' => $invitation->role->value,
                'via' => $viaCopyLink ? 'copied_link' : 'email',
            ], $user);
        });
    }
}
