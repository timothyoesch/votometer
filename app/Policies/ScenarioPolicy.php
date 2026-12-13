<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\Scenario;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Members see scenarios; owners and editors change assessments, unless the
 * scenario is locked (locking: Phase 7).
 */
class ScenarioPolicy
{
    use ChecksWorkspaceRole;

    public function view(Actor $actor, Scenario $scenario): bool
    {
        return $this->canRead($actor, $scenario->workspace_id);
    }

    public function assess(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->isLocked() && $this->canEdit($actor, $scenario->workspace_id);
    }
}
