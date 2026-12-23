<?php

namespace App\Notifications;

/**
 * «@name» in a comment (D-107).
 */
class MentionedInComment extends CommentNotification
{
    public function kind(): string
    {
        return 'mention';
    }
}
