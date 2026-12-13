<?php

namespace App\Parliament\Sync;

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Models\SyncRun;
use Closure;
use Throwable;

/**
 * Records a sync in `sync_runs`: running → succeeded | failed, with stats.
 */
class SyncRunner
{
    /**
     * @param  Closure(SyncRun): array{stats: array<string, mixed>, errors?: list<string>}  $work
     */
    public function run(SyncType $type, ?int $triggeredBy, Closure $work): SyncRun
    {
        $run = SyncRun::query()->create([
            'type' => $type,
            'status' => SyncStatus::Running,
            'started_at' => now(),
            'triggered_by' => $triggeredBy,
        ]);

        try {
            $result = $work($run);
        } catch (Throwable $e) {
            $run->update([
                'status' => SyncStatus::Failed,
                'finished_at' => now(),
                'error' => mb_substr($e->getMessage(), 0, 4000),
            ]);

            throw $e;
        }

        $errors = $result['errors'] ?? [];

        $run->update([
            'status' => $errors === [] ? SyncStatus::Succeeded : SyncStatus::Failed,
            'finished_at' => now(),
            'stats' => $result['stats'],
            'error' => $errors === [] ? null : implode("\n", $errors),
        ]);

        return $run;
    }
}
