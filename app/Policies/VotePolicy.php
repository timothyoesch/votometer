<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\Vote;
use App\Policies\Concerns\ChecksCommitteeVisibility;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Members read, owners and editors change (PLAN.md §3.1).
 */
class VotePolicy
{
    use ChecksCommitteeVisibility, ChecksWorkspaceRole;

    public function viewAny(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $this->canRead($actor, $workspaceId);
    }

    public function view(Actor $actor, Vote $vote): bool
    {
        return $this->canRead($actor, $vote->workspace_id) || $this->guestCanRead($actor, $vote->affair_id);
    }

    public function create(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $this->canEdit($actor, $workspaceId);
    }

    public function update(Actor $actor, Vote $vote): bool
    {
        return $this->canEdit($actor, $vote->workspace_id);
    }

    /**
     * Link or remove the official result; only affairs from Curia Vista have one.
     */
    public function linkResult(Actor $actor, Vote $vote): bool
    {
        // Kommissionen have no roll calls; their totals come with Phase 10 (D-103).
        return ! $vote->isCommitteeDecided() && $vote->affair->official_affair_id !== null && $this->canEdit($actor, $vote->workspace_id);
    }

    public function delete(Actor $actor, Vote $vote): bool
    {
        return $this->canEdit($actor, $vote->workspace_id);
    }
}
