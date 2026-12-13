<?php

namespace App\Jobs\Parliament;

use App\Enums\SyncType;
use App\Parliament\Sync\SyncRunner;
use App\Parliament\Sync\TopicSync;

class SyncTopicsJob extends SyncJob
{
    public function type(): SyncType
    {
        return SyncType::Topics;
    }

    public function handle(SyncRunner $runner, TopicSync $sync): void
    {
        $runner->run($this->type(), $this->triggeredBy, fn () => ['stats' => $sync->run()]);
    }
}
