<?php

namespace App\Tally;

use App\Models\Parliament\OfficialVote;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Parliament\Import\OfficialVoteFinder;
use App\Parliament\Import\OfficialVoteImporter;
use App\Parliament\Import\OfficialVoteImportException;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Links a vote to its official result. While linked, every scenario of the
 * vote is frozen (Scenario::isFrozen), so the expectations stay as they were.
 */
class OfficialResultService
{
    public function __construct(
        private readonly OfficialVoteFinder $finder,
        private readonly OfficialVoteImporter $importer,
        private readonly ScenarioRoster $roster,
    ) {}

    /**
     * @throws OfficialVoteImportException
     * @throws \RuntimeException when the source can't be reached
     */
    public function link(Vote $vote, string $sourceId, User $by): OfficialVote
    {
        $official = $vote->affair->officialAffair;
        $candidate = collect($this->finder->forVote($vote))->firstWhere('sourceId', $sourceId);

        // Only results of this affair and council.
        if ($official === null || $candidate === null) {
            throw new OfficialVoteImportException(__('results.errors.not_found'));
        }

        $result = $this->importer->import($candidate, $official);

        // Bring all scenarios up to date once more; from now on they stay as they are.
        $this->roster->mainScenario($vote, $by);
        foreach ($vote->scenarios()->get() as $scenario) {
            $this->roster->sync($scenario, $vote);
        }

        DB::transaction(function () use ($vote, $result) {
            // Wait for changes in progress: creating a scenario locks the vote,
            // changing an assessment locks its scenario.
            Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();
            Scenario::query()->where('vote_id', $vote->id)->orderBy('id')->lockForUpdate()->get();
            Vote::query()->whereKey($vote->id)->update(['official_vote_id' => $result->id]);
        });
        $vote->refresh();

        Audit::log('vote.result_linked', $vote, ['official_vote_id' => $result->id, 'source' => $result->source, 'source_id' => $result->source_id], $by);

        return $result;
    }

    public function unlink(Vote $vote, User $by): void
    {
        $previous = $vote->official_vote_id;
        Vote::query()->whereKey($vote->id)->update(['official_vote_id' => null]);
        $vote->refresh();

        Audit::log('vote.result_unlinked', $vote, ['official_vote_id' => $previous], $by);
    }
}
