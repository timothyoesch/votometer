<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Guest;
use App\Models\Scenario;
use App\Models\Vote;
use App\Policies\Concerns\ChecksCommitteeVisibility;
use App\Policies\Concerns\ChecksWorkspaceRole;
use Illuminate\Auth\Access\Response;

/**
 * Members see scenarios; owners and editors work on them. A locked scenario
 * is read-only; only the person who locked it, or a workspace owner, can
 * unlock it (PLAN.md §6.2). Guests see the scenarios of their affair; with an
 * editor link they also assess, create scenarios, and rename or delete their
 * own. The main scenario, locks and verifications stay with members (D-071).
 * Once the vote has its official result, nothing changes any more (D-076).
 */
class ScenarioPolicy
{
    use ChecksCommitteeVisibility, ChecksWorkspaceRole;

    public function view(Actor $actor, Scenario $scenario): bool
    {
        return $this->canRead($actor, $scenario->workspace_id)
            || $this->guestCanRead($actor, $scenario->vote->affair_id);
    }

    public function create(Actor $actor, Vote $vote): bool
    {
        return ! $vote->hasResult()
            && ($this->canEdit($actor, $vote->workspace_id) || $this->guestCanEdit($actor, $vote->affair_id));
    }

    public function assess(Actor $actor, Scenario $scenario): bool|Response
    {
        if (! $this->canEdit($actor, $scenario->workspace_id) && ! $this->guestCanEdit($actor, $scenario->vote->affair_id)) {
            return false;
        }

        // A page that was open when somebody linked the result needs to know why.
        return $scenario->isFrozen() ? Response::deny(__('results.frozen')) : ! $scenario->isLocked();
    }

    public function update(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->isLocked() && ($this->canEdit($actor, $scenario->workspace_id) || $this->isGuestsOwn($actor, $scenario));
    }

    public function setMain(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->is_main && ! $scenario->isFrozen() && $this->canEdit($actor, $scenario->workspace_id);
    }

    public function lock(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->isLocked() && $this->canEdit($actor, $scenario->workspace_id);
    }

    public function unlock(Actor $actor, Scenario $scenario): bool
    {
        if (! $scenario->isLocked() || $scenario->isFrozen()) {
            return false;
        }

        return $scenario->actorIs('locked_by', $actor)
            || $this->roleFor($actor, $scenario->workspace_id) === WorkspaceRole::Owner;
    }

    public function verify(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->isFrozen() && $this->canEdit($actor, $scenario->workspace_id);
    }

    public function delete(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->is_main && ! $scenario->isLocked()
            && ($this->canEdit($actor, $scenario->workspace_id) || $this->isGuestsOwn($actor, $scenario));
    }

    /**
     * Once members make it the main scenario, it is no longer the guest's.
     */
    private function isGuestsOwn(Actor $actor, Scenario $scenario): bool
    {
        return ! $scenario->is_main && $actor instanceof Guest && $scenario->created_by_guest_id === $actor->id
            && $this->guestCanEdit($actor, $scenario->vote->affair_id);
    }
}
