<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\User;
use App\Models\Workspace;

/**
 * Policies take an Actor so that guests (Phase 5) go through the same checks.
 * Guests are never members of a workspace; they only get access to one affair.
 */
class WorkspacePolicy
{
    public function viewAny(Actor $actor): bool
    {
        return $actor instanceof User;
    }

    /**
     * Creating a workspace makes one its owner, so the address must be
     * confirmed (D-092).
     */
    public function create(Actor $actor): bool
    {
        return $actor instanceof User && $actor->hasVerifiedEmail();
    }

    public function view(Actor $actor, Workspace $workspace): bool
    {
        return $actor instanceof User && $actor->isMemberOf($workspace);
    }

    public function update(Actor $actor, Workspace $workspace): bool
    {
        return $actor instanceof User && ($actor->roleIn($workspace)?->canManageWorkspace() ?? false);
    }

    public function delete(Actor $actor, Workspace $workspace): bool
    {
        return $this->update($actor, $workspace);
    }

    public function inviteMembers(Actor $actor, Workspace $workspace): bool
    {
        return $actor instanceof User && ($actor->roleIn($workspace)?->canInviteMembers() ?? false);
    }

    /**
     * Change roles and remove other members.
     */
    public function manageMembers(Actor $actor, Workspace $workspace): bool
    {
        return $this->update($actor, $workspace);
    }
}
