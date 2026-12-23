<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An owner added themselves to a Kreis (D-102). Link only: no Kreis name,
 * no Kommission, no workspace name.
 */
class OwnerJoinedCircle extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url) {}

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
            ->subject(__('circles.mail.subject'))
            ->line(__('circles.mail.intro'))
            ->action(__('circles.mail.action'), $this->url);
    }
}
