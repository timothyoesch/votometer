<?php

namespace App\Jobs\Parliament;

use App\Enums\SyncType;
use App\Parliament\Sync\PortraitSync;
use App\Parliament\Sync\SyncRunner;
use Carbon\CarbonImmutable;

class SyncPortraitsJob extends SyncJob
{
    public function __construct(?int $triggeredBy = null, public bool $force = false)
    {
        parent::__construct($triggeredBy);
    }

    public function type(): SyncType
    {
        return SyncType::Portraits;
    }

    public function handle(SyncRunner $runner, PortraitSync $sync): void
    {
        $runner->run($this->type(), $this->triggeredBy, function () use ($sync) {
            $stats = $sync->run(CarbonImmutable::today(), $this->force);

            return [
                'stats' => $stats,
                'errors' => $stats['failed'] > 0 ? ["{$stats['failed']} portrait download(s) failed."] : [],
            ];
        });
    }
}
