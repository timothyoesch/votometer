<?php

namespace App\Console\Commands;

use App\Models\NotificationPreference;
use App\Notifications\DailyDigest;
use App\Notifications\Digest\DigestBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * The daily digest (D-107): at 07:00 Zurich time, one e-mail per user and
 * workspace with something new since the last one; nothing if nothing.
 */
class SendDigestsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'votometer:digest';

    /**
     * @var string
     */
    protected $description = 'Tageszusammenfassungen verschicken';

    public function handle(DigestBuilder $builder): int
    {
        $now = CarbonImmutable::now();
        $sent = 0;

        NotificationPreference::query()
            ->where(fn ($q) => $q->where('digest_changes', true)->orWhere('digest_people', true)->orWhere('digest_followed', true)->orWhere('digest_tasks', true))
            ->whereHas('user', fn ($q) => $q->whereNull('deactivated_at'))
            ->with(['user', 'workspace'])
            ->each(function (NotificationPreference $preference) use ($builder, $now, &$sent) {
                // Only members still in the workspace.
                if ($preference->workspace->isLocked() || ! $preference->user->workspaces()->whereKey($preference->workspace_id)->exists()) {
                    return;
                }

                $since = $preference->digest_sent_at ?? $now->subDay();
                $sections = $builder->build($preference, $since, $now);

                if (! DigestBuilder::isEmpty($sections)) {
                    $preference->user->notify(new DailyDigest($preference->workspace, $sections));
                    $sent++;
                }

                $preference->forceFill(['digest_sent_at' => $now])->save();
            });

        $this->info("{$sent} digests sent.");

        return self::SUCCESS;
    }
}
