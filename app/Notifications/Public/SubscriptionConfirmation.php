<?php

namespace App\Notifications\Public;

use App\Models\Parliament\OfficialAffair;
use App\Notifications\Support\CommentText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Double opt-in for a subscription (D-109).
 */
class SubscriptionConfirmation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly OfficialAffair $affair, public readonly string $token) {}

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
            ->subject(__('public.mail.confirm.subject'))
            ->line(__('public.mail.confirm.intro', ['affair' => CommentText::plain("{$this->affair->short_number} {$this->affair->title_de}")]))
            ->action(__('public.mail.confirm.action'), route('public.subscriptions.confirm', $this->token))
            ->line(__('public.mail.confirm.ignore'));
    }
}
