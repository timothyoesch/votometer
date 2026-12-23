<?php

namespace App\Jobs\Public;

use App\Enums\Council;
use App\Models\Parliament\Person;
use App\Parliament\Public\MemberVotes;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Loads how a member voted in this legislature (D-109).
 */
class LoadMemberVotesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $personId, public readonly Council $council) {}

    public function uniqueId(): string
    {
        return "{$this->personId}:{$this->council->value}";
    }

    public function handle(MemberVotes $votes): void
    {
        $person = Person::query()->findOrFail($this->personId);

        try {
            $votes->load($person, $this->council);
        } catch (Throwable $e) {
            $votes->markFailed($person, $this->council);
            report($e);
        }
    }
}
