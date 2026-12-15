<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\Affair;
use App\Models\Result;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Members and guests of the affair read, owners and editors change (D-071).
 */
class ResultPolicy
{
    use ChecksWorkspaceRole;

    public function view(Actor $actor, Result $result): bool
    {
        return $this->canRead($actor, $result->workspace_id) || $this->guestCanRead($actor, $result->affair_id);
    }

    /**
     * Only affairs from Curia Vista have official results.
     */
    public function create(Actor $actor, Affair $affair): bool
    {
        return $affair->isImported() && $this->canEdit($actor, $affair->workspace_id);
    }

    public function update(Actor $actor, Result $result): bool
    {
        return $this->canEdit($actor, $result->workspace_id);
    }

    public function delete(Actor $actor, Result $result): bool
    {
        return $this->canEdit($actor, $result->workspace_id);
    }
}
