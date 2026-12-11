<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\User;
use App\Models\WorkspaceInvitation;

class WorkspaceInvitationPolicy
{
    public function delete(Actor $actor, WorkspaceInvitation $invitation): bool
    {
        return $actor instanceof User
            && ($actor->roleIn($invitation->workspace)?->canInviteMembers() ?? false);
    }
}
