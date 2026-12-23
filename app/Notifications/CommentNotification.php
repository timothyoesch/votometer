<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Notifications\Support\CommentText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A comment that concerns someone (D-107): always in the bell, by e-mail if
 * they want it. The bell stores IDs only and reads the comment when shown,
 * so an edited or deleted comment never lingers in it.
 */
abstract class CommentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly Comment $comment,
        public readonly string $authorName,
        public readonly bool $byMail,
    ) {
        // Sent once the comment is saved, never for a rolled-back one.
        $this->afterCommit();
    }

    /** mention|reply */
    abstract public function kind(): string;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->byMail ? ['database', 'broadcast', 'mail'] : ['database', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $kind = $this->kind();
        $mail = (new MailMessage)
            ->subject(__("notifications.mail.{$kind}.subject"))
            ->line(__("notifications.mail.{$kind}.intro", ['name' => CommentText::plain($this->authorName)]));

        $where = CommentText::where($this->comment);
        if ($where !== null) {
            $mail->line(__('notifications.mail.where', ['where' => CommentText::plain($where)]));
        }

        if (CommentText::mayQuote($this->comment)) {
            CommentText::quote($mail, $this->comment);
        } else {
            $mail->line(__('notifications.mail.link_only'));
        }

        $mail->action(__('notifications.mail.open'), CommentText::url($this->comment));

        return CommentText::footer($mail, $notifiable);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'comment_id' => $this->comment->id,
            'workspace_id' => $this->comment->workspace_id,
            'author' => $this->authorName,
            'url' => CommentText::url($this->comment),
        ];
    }

    /**
     * Only that something arrived: the bell fetches the rest.
     */
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage(['kind' => $this->kind()]);
    }
}
