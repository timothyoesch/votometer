<?php

namespace App\Jobs\Parliament;

use App\Actions\Affairs\RefreshOfficialAffair;
use App\Enums\SyncType;
use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Public\Subscription;
use App\Models\Scopes\WorkspaceScope;
use App\Parliament\Import\AffairNotFoundException;
use App\Parliament\Import\NewOfficialVotes;
use App\Parliament\Sync\SyncRunner;
use Throwable;

/**
 * Nightly, and every two hours on session days (D-094): refreshes every
 * official affair that a workspace tracks (status, bills, topics, relations,
 * rapporteurs, decisions) and stores its new official votes. What changed
 * goes into the change log.
 */
class SyncAffairsJob extends SyncJob
{
    public function type(): SyncType
    {
        return SyncType::Affairs;
    }

    public function handle(SyncRunner $runner, RefreshOfficialAffair $refresh, NewOfficialVotes $newVotes): void
    {
        $runner->run($this->type(), $this->triggeredBy, function () use ($refresh, $newVotes) {
            $tracked = Affair::query()->withoutGlobalScope(WorkspaceScope::class)
                ->whereNotNull('official_affair_id')
                ->distinct()
                ->pluck('official_affair_id')
                // Also what public subscribers follow (D-109).
                ->merge(Subscription::query()->whereNotNull('confirmed_at')->distinct()->pluck('official_affair_id'))
                ->unique()
                ->values();

            $stats = ['affairs' => $tracked->count(), 'refreshed' => 0, 'workspace_affairs' => 0, 'new_results' => 0, 'not_found' => [], 'failed' => [], 'results_failed' => []];

            foreach (OfficialAffair::query()->whereIn('id', $tracked)->orderBy('short_number')->get() as $official) {
                try {
                    $stats['workspace_affairs'] += $refresh->handle($official);
                    $stats['refreshed']++;
                } catch (AffairNotFoundException) {
                    $stats['not_found'][] = $official->short_number;

                    continue;
                } catch (Throwable $e) {
                    $stats['failed'][] = $official->short_number.': '.$e->getMessage();

                    continue;
                }

                $found = $newVotes->handle($official);
                $stats['new_results'] += $found['found'];
                array_push($stats['results_failed'], ...array_map(fn (string $f) => "{$official->short_number} {$f}", $found['failed']));
            }

            return [
                'stats' => $stats,
                'errors' => $stats['failed'] === [] ? [] : ['Affairs could not be refreshed: '.implode(', ', array_map(fn ($f) => strtok($f, ':'), $stats['failed']))],
            ];
        });
    }
}
