<?php

namespace App\Policies\Concerns;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Guest;
use App\Models\User;
use App\Models\WorkspaceMembership;
use App\Support\CurrentWorkspace;

/**
 * Role of an actor in the workspace a record belongs to. Records from another
 * workspace get no role, even if the global scope was bypassed somewhere.
 * Guests have no role in a workspace, only in their one affair: policies that
 * let them in say so with guestCanRead() / guestCanEdit(); all others stay
 * closed to them.
 */
trait ChecksWorkspaceRole
{
    protected function roleFor(Actor $actor, string $workspaceId): ?WorkspaceRole
    {
        if (! $actor instanceof User) {
            return null;
        }

        $membership = WorkspaceMembership::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->id)
            ->first();

        return $membership?->role;
    }

    protected function canRead(Actor $actor, string $workspaceId): bool
    {
        return $this->roleFor($actor, $workspaceId) !== null;
    }

    protected function canEdit(Actor $actor, string $workspaceId): bool
    {
        return $this->roleFor($actor, $workspaceId)?->canEditContent() ?? false;
    }

    protected function guestCanRead(Actor $actor, ?string $affairId): bool
    {
        return $actor instanceof Guest && $actor->roleInAffair($affairId) !== null;
    }

    protected function guestCanEdit(Actor $actor, ?string $affairId): bool
    {
        return $actor instanceof Guest && ($actor->roleInAffair($affairId)?->canEditContent() ?? false);
    }

    /**
     * For checks without a record ("create"): the workspace of the request.
     */
    protected function currentWorkspaceId(): ?string
    {
        return app(CurrentWorkspace::class)->id();
    }
}
