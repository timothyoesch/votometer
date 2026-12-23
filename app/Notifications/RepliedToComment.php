<?php

namespace App\Notifications;

/**
 * A reply to one's own comment (D-107).
 */
class RepliedToComment extends CommentNotification
{
    public function kind(): string
    {
        return 'reply';
    }
}
