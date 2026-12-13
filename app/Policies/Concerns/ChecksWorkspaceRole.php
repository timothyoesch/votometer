<?php

namespace App\Policies\Concerns;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceMembership;
use App\Support\CurrentWorkspace;

/**
 * Role of an actor in the workspace a record belongs to. Records from another
 * workspace get no role, even if the global scope was bypassed somewhere.
 * Guests (Phase 5) will get access to their one affair here.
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

    /**
     * For checks without a record ("create"): the workspace of the request.
     */
    protected function currentWorkspaceId(): ?string
    {
        return app(CurrentWorkspace::class)->id();
    }
}
