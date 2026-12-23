<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Models\Task;
use App\Models\User;
use App\Policies\Concerns\ChecksCommitteeVisibility;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Tasks (D-108): every member reads them, editors and owners write them,
 * and whoever a task is assigned to may tick it off. Guests have none.
 */
class TaskPolicy
{
    use ChecksCommitteeVisibility, ChecksWorkspaceRole;

    public function viewAny(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $actor instanceof User && $this->canRead($actor, $workspaceId);
    }

    public function create(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $actor instanceof User && $this->canEdit($actor, $workspaceId);
    }

    public function update(Actor $actor, Task $task): bool
    {
        return $actor instanceof User && $this->canEdit($actor, $task->workspace_id);
    }

    public function complete(Actor $actor, Task $task): bool
    {
        return $this->update($actor, $task)
            || ($actor instanceof User && $task->assignee_id === $actor->id && $this->canRead($actor, $task->workspace_id));
    }

    public function delete(Actor $actor, Task $task): bool
    {
        return $this->update($actor, $task);
    }
}
