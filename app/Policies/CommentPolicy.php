<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Comment;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Every member may comment (viewers too; guests from Phase 5). Authors edit
 * their own comments; authors and owners delete them.
 */
class CommentPolicy
{
    use ChecksWorkspaceRole;

    public function create(Actor $actor): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return $workspaceId !== null && $this->canRead($actor, $workspaceId);
    }

    public function update(Actor $actor, Comment $comment): bool
    {
        return ! $comment->trashed() && $comment->actorIs('author', $actor) && $this->canRead($actor, $comment->workspace_id);
    }

    public function delete(Actor $actor, Comment $comment): bool
    {
        if ($comment->trashed()) {
            return false;
        }

        return ($comment->actorIs('author', $actor) && $this->canRead($actor, $comment->workspace_id))
            || $this->roleFor($actor, $comment->workspace_id) === WorkspaceRole::Owner;
    }
}
