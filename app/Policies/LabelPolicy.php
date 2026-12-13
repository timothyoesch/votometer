<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\Label;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Members read, owners and editors change (PLAN.md §3.1).
 */
class LabelPolicy
{
    use ChecksWorkspaceRole;

    public function viewAny(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $this->canRead($actor, $workspaceId);
    }

    public function view(Actor $actor, Label $label): bool
    {
        return $this->canRead($actor, $label->workspace_id);
    }

    public function create(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $this->canEdit($actor, $workspaceId);
    }

    public function update(Actor $actor, Label $label): bool
    {
        return $this->canEdit($actor, $label->workspace_id);
    }

    public function delete(Actor $actor, Label $label): bool
    {
        return $this->canEdit($actor, $label->workspace_id);
    }
}
