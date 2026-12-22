<?php

namespace App\Policies;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\Comment;
use App\Policies\Concerns\ChecksCommitteeVisibility;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * Every member may comment (viewers too, and guests in their affair). Authors edit
 * their own comments; authors and owners delete them.
 */
class CommentPolicy
{
    use ChecksCommitteeVisibility, ChecksWorkspaceRole;

    /**
     * @param  Affair|null  $affair  guests may only comment in their own affair
     */
    public function create(Actor $actor, ?Affair $affair = null): bool
    {
        $workspaceId = $this->currentWorkspaceId();

        return ($workspaceId !== null && $this->canRead($actor, $workspaceId)) || $this->guestCanRead($actor, $affair?->id);
    }

    public function update(Actor $actor, Comment $comment): bool
    {
        return ! $comment->trashed() && $comment->actorIs('author', $actor) && $this->takesPart($actor, $comment);
    }

    public function delete(Actor $actor, Comment $comment): bool
    {
        if ($comment->trashed()) {
            return false;
        }

        return ($comment->actorIs('author', $actor) && $this->takesPart($actor, $comment))
            || $this->roleFor($actor, $comment->workspace_id) === WorkspaceRole::Owner;
    }

    private function takesPart(Actor $actor, Comment $comment): bool
    {
        return $this->canRead($actor, $comment->workspace_id) || $this->guestCanRead($actor, $comment->affair_id);
    }
}
