<?php

namespace App\Console\Commands;

use App\Enums\SyncStatus;
use App\Models\SyncRun;
use App\Models\User;
use App\Notifications\SyncTakesLong;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/**
 * Every five minutes: tells the super admins once per run when a parliament
 * sync runs, or ran, longer than the limit. Catches runs whose worker died,
 * which would stay «Läuft» for ever (D-113).
 */
class WatchSyncsCommand extends Command
{
    protected $signature = 'votometer:watch-syncs';

    protected $description = 'Superadmins informieren, wenn eine Synchronisierung zu lange dauert';

    public function handle(): int
    {
        $limit = (int) config('votometer.parliament.slow_sync_minutes', 15);
        $threshold = now()->subMinutes($limit);

        $runs = SyncRun::query()
            ->whereNull('slow_notified_at')
            // Only recent runs: older ones are history, not news.
            ->where('started_at', '>', now()->subDay())
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('status', SyncStatus::Running)->where('started_at', '<', $threshold))
                ->orWhereRaw('finished_at - started_at > make_interval(mins => ?)', [$limit]))
            ->get();

        if ($runs->isEmpty()) {
            return self::SUCCESS;
        }

        $admins = User::query()->where('is_super_admin', true)->whereNull('deactivated_at')->get();

        foreach ($runs as $run) {
            $minutes = (int) $run->started_at->diffInMinutes($run->finished_at ?? now());
            Notification::send($admins, new SyncTakesLong($run, $minutes));
            $run->update(['slow_notified_at' => now()]);
            $this->line("{$run->type->label()}: {$minutes} Min.");
        }

        return self::SUCCESS;
    }
}
