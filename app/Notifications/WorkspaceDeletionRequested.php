<?php

namespace App\Notifications;

use App\Models\Workspace;
use App\Notifications\Support\CommentText;
use App\Workspaces\WorkspaceDeletion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Another owner asked to delete the workspace (D-111).
 */
class WorkspaceDeletionRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Workspace $workspace, public readonly string $requestedBy) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('workspaces.deletion.mail.subject'))
            ->line(__('workspaces.deletion.mail.intro', [
                'name' => CommentText::plain($this->requestedBy),
                'workspace' => CommentText::plain($this->workspace->name),
                'days' => WorkspaceDeletion::DAYS,
            ]))
            ->line(__('workspaces.deletion.mail.undo'));

        return CommentText::footer($mail, $notifiable);
    }
}
