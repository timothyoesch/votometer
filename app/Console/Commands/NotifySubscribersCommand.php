<?php

namespace App\Console\Commands;

use App\Enums\OfficialChangeKind;
use App\Http\Controllers\Public\SubscriptionController;
use App\Models\Parliament\OfficialChange;
use App\Models\Public\Subscription;
use App\Notifications\Public\AffairChanged;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Tells public subscribers what changed in their Geschäft (D-109) and
 * forgets subscriptions that were never confirmed.
 */
class NotifySubscribersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'votometer:notify-subscribers';

    /**
     * @var string
     */
    protected $description = 'Öffentliche Abonnements über Änderungen informieren';

    /** What a subscriber hears about. */
    public const array KINDS = [OfficialChangeKind::Status, OfficialChangeKind::Resolution, OfficialChangeKind::Result, OfficialChangeKind::Title];

    public function handle(): int
    {
        $pruned = Subscription::query()->whereNull('confirmed_at')->where('created_at', '<', now()->subDays(7))->delete();
        $sent = 0;

        Subscription::query()->whereNotNull('confirmed_at')->with('affair')->each(function (Subscription $subscription) use (&$sent) {
            $changes = OfficialChange::query()
                ->where('official_affair_id', $subscription->official_affair_id)
                ->where('id', '>', $subscription->last_change_id ?? 0)
                ->whereIn('kind', array_map(fn (OfficialChangeKind $k) => $k->value, self::KINDS))
                ->orderBy('id')
                ->get();

            if ($changes->isEmpty()) {
                return;
            }

            $subscription->last_change_id = (int) $changes->max('id');
            $subscription->save();

            Notification::route('mail', $subscription->email)->notify(new AffairChanged($subscription->affair, array_values($changes->map(fn (OfficialChange $c) => [
                'label' => $c->kind->label(),
                'summary' => $c->summary(),
                'date' => ($c->occurred_on ?? $c->detected_at)->format('d.m.Y'),
            ])->all()), SubscriptionController::unsubscribeUrl($subscription)));
            $sent++;
        });

        $this->info("{$sent} e-mails sent, {$pruned} unconfirmed subscriptions removed.");

        return self::SUCCESS;
    }
}
