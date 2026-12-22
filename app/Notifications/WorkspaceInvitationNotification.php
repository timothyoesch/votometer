<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Kept deliberately minimal (PLAN.md §7.5): no workspace name in the subject
 * or body. The invitee sees the details after opening the link.
 *
 * Sent from the queue (D-092). The payload holds the plain token, so it is
 * encrypted.
 */
class WorkspaceInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly WorkspaceInvitation $invitation,
        private readonly string $token,
    ) {}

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
            ->subject(__('workspaces.invitations.mail.subject'))
            ->line(__('workspaces.invitations.mail.intro', ['name' => $this->invitation->inviter->name ?? config('app.name')]))
            ->action(__('workspaces.invitations.mail.action'), route('invitations.show', $this->token))
            ->line(__('workspaces.invitations.mail.expiry', ['date' => $this->invitation->expires_at->isoFormat('L')]))
            ->line(__('workspaces.invitations.mail.ignore'));
    }
}
