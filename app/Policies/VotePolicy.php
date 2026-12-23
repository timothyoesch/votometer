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
        // Kommissionen have no roll calls, only official totals (D-103, D-106).
        return ! $vote->isCommitteeDecided() && $vote->affair->official_affair_id !== null && $this->canEdit($actor, $vote->workspace_id);
    }

    /**
     * Substitutes and the presiding member of a Kommissions-Entscheid; fixed
     * with its result, like the scenarios (D-106).
     */
    public function manageCommittee(Actor $actor, Vote $vote): bool
    {
        return $vote->isCommitteeDecided() && ! $vote->hasResult() && $this->canEdit($actor, $vote->workspace_id);
    }

    /**
     * Enter or remove the official totals of a Kommissions-Entscheid (D-106).
     */
    public function enterCommitteeResult(Actor $actor, Vote $vote): bool
    {
        return $vote->isCommitteeDecided() && $this->canEdit($actor, $vote->workspace_id);
    }

    public function delete(Actor $actor, Vote $vote): bool
    {
        return $this->canEdit($actor, $vote->workspace_id);
    }
}
