<?php

namespace App\Jobs\Parliament;

use App\Actions\Affairs\RefreshOfficialAffair;
use App\Enums\SyncType;
use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Scopes\WorkspaceScope;
use App\Parliament\Import\AffairNotFoundException;
use App\Parliament\Sync\SyncRunner;
use Throwable;

/**
 * Nightly: refreshes every official affair that a workspace tracks
 * (status, bills, topics, relations, rapporteurs).
 */
class SyncAffairsJob extends SyncJob
{
    public function type(): SyncType
    {
        return SyncType::Affairs;
    }

    public function handle(SyncRunner $runner, RefreshOfficialAffair $refresh): void
    {
        $runner->run($this->type(), $this->triggeredBy, function () use ($refresh) {
            $tracked = Affair::query()->withoutGlobalScope(WorkspaceScope::class)
                ->whereNotNull('official_affair_id')
                ->distinct()
                ->pluck('official_affair_id');

            $stats = ['affairs' => $tracked->count(), 'refreshed' => 0, 'workspace_affairs' => 0, 'not_found' => [], 'failed' => []];

            foreach (OfficialAffair::query()->whereIn('id', $tracked)->orderBy('short_number')->get() as $official) {
                try {
                    $stats['workspace_affairs'] += $refresh->handle($official);
                    $stats['refreshed']++;
                } catch (AffairNotFoundException) {
                    $stats['not_found'][] = $official->short_number;
                } catch (Throwable $e) {
                    $stats['failed'][] = $official->short_number.': '.$e->getMessage();
                }
            }

            return [
                'stats' => $stats,
                'errors' => $stats['failed'] === [] ? [] : ['Affairs could not be refreshed: '.implode(', ', array_map(fn ($f) => strtok($f, ':'), $stats['failed']))],
            ];
        });
    }
}
