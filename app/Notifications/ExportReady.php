<?php

namespace App\Notifications;

use App\Models\WorkspaceExport;
use App\Notifications\Support\CommentText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * The export is ready (D-111): a link only, signed, valid 24 hours.
 */
class ExportReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly WorkspaceExport $export) {}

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
            ->subject(__('exports.mail.subject'))
            ->line(__('exports.mail.intro'))
            ->action(__('exports.mail.action'), self::downloadUrl($this->export))
            ->line(__('exports.mail.expires', ['hours' => WorkspaceExport::HOURS]));

        return CommentText::footer($mail, $notifiable);
    }

    public static function downloadUrl(WorkspaceExport $export): string
    {
        $export->loadMissing('workspace');

        return URL::temporarySignedRoute('workspaces.exports.download', $export->expires_at ?? now()->addHours(WorkspaceExport::HOURS), [
            'workspace' => $export->workspace->slug,
            'export' => $export->id,
        ]);
    }
}
