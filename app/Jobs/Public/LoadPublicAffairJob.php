<?php

namespace App\Jobs\Public;

use App\Parliament\Public\PublicAffairs;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Loads a Geschäft for its public page (D-109).
 */
class LoadPublicAffairJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly string $shortNumber) {}

    public function uniqueId(): string
    {
        return $this->shortNumber;
    }

    public function handle(PublicAffairs $affairs): void
    {
        try {
            $affairs->load($this->shortNumber);
        } catch (Throwable $e) {
            // The page stops waiting and says so.
            Cache::put("public:affair-failed:{$this->shortNumber}", true, 600);
            report($e);
        }
    }
}
