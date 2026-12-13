<?php

namespace App\Jobs\Parliament;

use App\Enums\SyncType;
use App\Parliament\RosterHealthCheck;
use App\Parliament\Sync\MemberSync;
use App\Parliament\Sync\SyncRunner;
use Carbon\CarbonImmutable;

class SyncParliamentMembersJob extends SyncJob
{
    public function type(): SyncType
    {
        return SyncType::Members;
    }

    public function handle(SyncRunner $runner, MemberSync $sync, RosterHealthCheck $health): void
    {
        $runner->run($this->type(), $this->triggeredBy, function () use ($sync, $health) {
            $today = CarbonImmutable::today();
            $stats = $sync->run($today);
            $report = $health->check($today);

            return [
                'stats' => [...$stats, 'health' => $report],
                'errors' => $report['errors'] === [] ? [] : ['Roster checks failed: '.count($report['errors']).' error(s), see stats.health.'],
            ];
        });
    }
}
