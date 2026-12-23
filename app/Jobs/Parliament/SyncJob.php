<?php

namespace App\Jobs\Parliament;

use App\Enums\SyncType;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Base for the parliament sync jobs: own queue with a long timeout
 * (config/horizon.php "supervisor-sync"), never two of a kind at once,
 * no automatic retries (the next scheduled run or the admin button retries).
 */
abstract class SyncJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public int $uniqueFor = 3600;

    public function __construct(public ?int $triggeredBy = null)
    {
        $this->timeout = (int) config('votometer.parliament.job_timeout', 1800);
        $this->onConnection((string) config('votometer.parliament.queue_connection'));
        $this->onQueue((string) config('votometer.parliament.queue'));
    }

    abstract public function type(): SyncType;

    public function uniqueId(): string
    {
        return $this->type()->value;
    }
}
