<?php

namespace App\Notifications;

use App\Models\Comment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * «@name» in a comment. Deliberately minimal: no comment text, no affair
 * title, no stances (PLAN.md §7.5) – only a link into the app.
 */
class MentionedInComment extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Comment $comment, public readonly string $authorName, public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('comments.mail.subject'))
            ->line(__('comments.mail.intro', ['name' => $this->authorName]))
            ->action(__('comments.mail.action'), $this->url);
    }
}
