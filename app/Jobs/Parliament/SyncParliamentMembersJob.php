<?php

namespace App\Jobs\Parliament;

use App\Enums\SyncType;
use App\Parliament\RosterHealthCheck;
use App\Parliament\Sync\LobbywatchSync;
use App\Parliament\Sync\MemberSync;
use App\Parliament\Sync\SyncRunner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncParliamentMembersJob extends SyncJob
{
    public function type(): SyncType
    {
        return SyncType::Members;
    }

    public function handle(SyncRunner $runner, MemberSync $sync, RosterHealthCheck $health, LobbywatchSync $lobbywatch): void
    {
        $runner->run($this->type(), $this->triggeredBy, function () use ($sync, $health, $lobbywatch) {
            $today = CarbonImmutable::today();
            $stats = $sync->run($today);
            $report = $health->check($today);

            // Lobbywatch is a second source (D-100): an outage keeps
            // yesterday's data and does not fail the members sync.
            try {
                $stats['lobbywatch'] = $lobbywatch->run($today);
            } catch (Throwable $e) {
                Log::warning('Lobbywatch sync failed', ['error' => $e->getMessage()]);
                $stats['lobbywatch'] = ['error' => $e->getMessage()];
            }

            return [
                'stats' => [...$stats, 'health' => $report],
                'errors' => $report['errors'] === [] ? [] : ['Roster checks failed: '.count($report['errors']).' error(s), see stats.health.'],
            ];
        });
    }
}
