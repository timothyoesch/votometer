<?php

namespace App\Jobs\Public;

use App\Parliament\Public\PublicAffairs;
use App\Parliament\Public\VoteKey;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Loads one official vote with all its votings for its public page (D-109).
 */
class LoadPublicVoteJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly string $shortNumber, public readonly string $key) {}

    public function uniqueId(): string
    {
        return $this->key;
    }

    public function handle(PublicAffairs $affairs): void
    {
        $key = VoteKey::parse($this->key);
        $affair = $affairs->stored($this->shortNumber) ?? $affairs->load($this->shortNumber);

        if ($key === null || $affair === null || $affairs->loadVote($affair, $key) === null) {
            Cache::put("public:vote-missing:{$this->key}", true, 600);
        }
    }
}
