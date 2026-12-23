<?php

namespace App\Notifications;

use App\Filament\Resources\SyncRuns\SyncRunResource;
use App\Models\SyncRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the super admins: a parliament sync runs or ran longer than the limit
 * (D-113).
 */
class SyncTakesLong extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SyncRun $run, public readonly int $minutes) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $type = $this->run->type->label();
        $started = $this->run->started_at->timezone('Europe/Zurich')->format('d.m.Y H:i');

        return (new MailMessage)
            ->subject(__('parliament.sync.slow.subject', ['type' => $type]))
            ->line($this->run->finished_at === null
                ? __('parliament.sync.slow.running', ['type' => $type, 'started' => $started, 'minutes' => $this->minutes])
                : __('parliament.sync.slow.finished', ['type' => $type, 'started' => $started, 'minutes' => $this->minutes]))
            ->line(__('parliament.sync.slow.hint', ['timeout' => intdiv((int) config('votometer.parliament.job_timeout', 1800), 60)]))
            ->action(__('parliament.sync.slow.action'), SyncRunResource::getUrl('view', ['record' => $this->run], panel: 'admin'));
    }
}
