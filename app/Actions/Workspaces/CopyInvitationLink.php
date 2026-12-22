<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Support\Audit;
use Illuminate\Validation\ValidationException;

/**
 * «Link kopieren» for an open invitation whose e-mail didn't arrive (D-092):
 * a personal link with a token of its own. The e-mailed link stays valid; an
 * earlier copied link stops working.
 */
class CopyInvitationLink
{
    /**
     * @return string the link, shown once
     */
    public function handle(WorkspaceInvitation $invitation, User $actor): string
    {
        if (! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.invalid')]);
        }

        // Owners need a confirmed address, which a copied link can't give.
        if ($invitation->role === WorkspaceRole::Owner) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.no_link_for_owners')]);
        }

        $token = $invitation->issueCopyToken();

        Audit::log('workspace.invitation_link_copied', $invitation->workspace, ['invitation_id' => $invitation->id], $actor);

        return route('invitations.show', $token);
    }
}
