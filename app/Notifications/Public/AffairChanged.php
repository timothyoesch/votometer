<?php

namespace App\Notifications\Public;

use App\Models\Parliament\OfficialAffair;
use App\Notifications\Support\CommentText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * What changed in a subscribed Geschäft (D-109), from `official_changes`.
 */
class AffairChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{label: string, summary: string, date: string}>  $changes
     */
    public function __construct(public readonly OfficialAffair $affair, public readonly array $changes, public readonly string $unsubscribeUrl) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $unsubscribe = $this->unsubscribeUrl;
        $mail = (new MailMessage)
            ->subject(__('public.mail.changed.subject', ['number' => $this->affair->short_number]))
            ->line(__('public.mail.changed.intro', ['affair' => CommentText::plain("{$this->affair->short_number} {$this->affair->title_de}")]));

        foreach ($this->changes as $change) {
            $mail->line('- '.CommentText::plain("{$change['date']} · {$change['label']}: {$change['summary']}"));
        }

        return $mail
            ->action(__('public.mail.changed.action'), route('public.affairs.show', $this->affair->short_number))
            ->line(__('public.mail.unsubscribe', ['url' => $unsubscribe]))
            ->withSymfonyMessage(fn (Email $message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>"));
    }
}
