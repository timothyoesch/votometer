<?php

namespace App\Notifications;

use App\Models\Workspace;
use App\Notifications\Support\CommentText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The daily digest for one workspace (D-107): official changes, comments on
 * members one is Pat*in of, comments in followed Geschäfte.
 */
class DailyDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $sections  from DigestBuilder
     */
    public function __construct(public readonly Workspace $workspace, public readonly array $sections) {}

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
            ->subject(__('notifications.digest.subject'))
            ->line(__('notifications.digest.intro', ['workspace' => CommentText::plain($this->workspace->name)]));

        foreach (['tasks', 'changes', 'people', 'followed'] as $key) {
            if ($this->sections[$key] === []) {
                continue;
            }

            $mail->line('**'.($key === 'tasks' ? __('tasks.digest.section') : __("notifications.digest.sections.{$key}")).'**');
            foreach ($this->sections[$key] as $item) {
                $mail->line($this->line($key, $item));
            }
            if (isset($this->sections['more'][$key])) {
                $mail->line(__('notifications.digest.more', ['count' => $this->sections['more'][$key]]));
            }
        }

        $mail->action(__('notifications.digest.open'), route('workspaces.show', $this->workspace->slug));

        return CommentText::footer($mail, $notifiable);
    }

    /**
     * @param  array<string, string|null>  $item
     */
    private function line(string $key, array $item): string
    {
        $where = $item['where'] === null ? '' : CommentText::plain($item['where']).': ';
        $link = ' ['.__('notifications.digest.link').']('.$item['url'].')';

        if ($key === 'tasks') {
            return '- '.CommentText::plain((string) $item['text']).' ('.$item['when'].')'.$link;
        }

        if ($key === 'changes') {
            return '- '.$where.CommentText::plain((string) $item['text']).$link;
        }

        $what = $item['contact'] !== null
            ? __('notifications.digest.contact', ['author' => CommentText::plain((string) $item['author'])])
            : CommentText::plain((string) $item['author']).': «'.CommentText::plain((string) $item['text']).'»';

        return '- '.$where.$what.$link;
    }
}
