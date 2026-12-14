<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Scenario;
use App\Models\Vote;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Members see scenarios; owners and editors work on them. A locked scenario
 * is read-only; only the person who locked it, or a workspace owner, can
 * unlock it (PLAN.md §6.2).
 */
class ScenarioPolicy
{
    use ChecksWorkspaceRole;

    public function view(Actor $actor, Scenario $scenario): bool
    {
        return $this->canRead($actor, $scenario->workspace_id);
    }

    public function create(Actor $actor, Vote $vote): bool
    {
        return $this->canEdit($actor, $vote->workspace_id);
    }

    public function assess(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->isLocked() && $this->canEdit($actor, $scenario->workspace_id);
    }

    public function update(Actor $actor, Scenario $scenario): bool
    {
        return $this->assess($actor, $scenario);
    }

    public function setMain(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->is_main && $this->canEdit($actor, $scenario->workspace_id);
    }

    public function lock(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->isLocked() && $this->canEdit($actor, $scenario->workspace_id);
    }

    public function unlock(Actor $actor, Scenario $scenario): bool
    {
        if (! $scenario->isLocked()) {
            return false;
        }

        return $scenario->actorIs('locked_by', $actor)
            || $this->roleFor($actor, $scenario->workspace_id) === WorkspaceRole::Owner;
    }

    public function verify(Actor $actor, Scenario $scenario): bool
    {
        return $this->canEdit($actor, $scenario->workspace_id);
    }

    public function delete(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->is_main && ! $scenario->isLocked() && $this->canEdit($actor, $scenario->workspace_id);
    }
}
