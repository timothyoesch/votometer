<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\AffairDocument;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Members read, owners and editors change (PLAN.md §3.1).
 */
class AffairDocumentPolicy
{
    use ChecksWorkspaceRole;

    public function viewAny(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $this->canRead($actor, $workspaceId);
    }

    public function view(Actor $actor, AffairDocument $affairDocument): bool
    {
        return $this->canRead($actor, $affairDocument->workspace_id) || $this->guestCanRead($actor, $affairDocument->affair_id);
    }

    public function create(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $this->canEdit($actor, $workspaceId);
    }

    public function update(Actor $actor, AffairDocument $affairDocument): bool
    {
        return $this->canEdit($actor, $affairDocument->workspace_id);
    }

    public function delete(Actor $actor, AffairDocument $affairDocument): bool
    {
        return $this->canEdit($actor, $affairDocument->workspace_id);
    }
}
