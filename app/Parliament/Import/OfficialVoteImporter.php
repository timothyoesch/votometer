<?php

namespace App\Parliament\Import;

use App\Enums\OfficialDecision;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\OfficialVoting;
use App\Models\Parliament\Person;
use App\Parliament\ODataClient;
use App\Parliament\OpenParlDataClient;
use App\Parliament\Sync\Upserter;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Stores an official vote with every member's decision in the global
 * parliament tables. Idempotent. An unknown code or person stops the import:
 * a comparison with silently missing members would be wrong.
 *
 * A vote stored within `reuse_hours` is reused; older ones are fetched again
 * and take over corrections of the source (D-078, D-094).
 */
class OfficialVoteImporter
{
    public function __construct(
        private readonly ODataClient $odata,
        private readonly OpenParlDataClient $openParlData,
    ) {}

    /**
     * @throws OfficialVoteImportException when the result can't be used
     * @throws \RuntimeException when the source can't be reached
     */
    public function import(OfficialVoteCandidate $candidate, OfficialAffair $affair, bool $force = false): OfficialVote
    {
        $stored = OfficialVote::query()->where('source', $candidate->source)->where('source_id', $candidate->sourceId)->first();

        if (! $force && $stored?->synced_at !== null && $stored->synced_at->gt(now()->subHours((int) config('votometer.parliament.reuse_hours')))) {
            return $stored;
        }

        $decisions = $candidate->source === 'odata' ? $this->fromOData($candidate) : $this->fromOpenParlData($candidate);

        if ($decisions === []) {
            throw new OfficialVoteImportException(__('results.errors.no_votings'));
        }

        $people = Person::query()->whereIn('person_number', array_keys($decisions))->pluck('id', 'person_number');
        $unknown = array_diff(array_keys($decisions), $people->keys()->all());

        if ($unknown !== []) {
            throw new OfficialVoteImportException(__('results.errors.unknown_people', ['numbers' => implode(', ', $unknown)]));
        }

        return DB::transaction(function () use ($candidate, $affair, $decisions, $people) {
            $count = fn (OfficialDecision ...$of): int => count(array_filter($decisions, fn ($d) => in_array($d, $of, true)));

            $vote = OfficialVote::query()->updateOrCreate(
                ['source' => $candidate->source, 'source_id' => $candidate->sourceId],
                [
                    'council' => $candidate->council,
                    'voted_at' => $candidate->votedAt,
                    'official_affair_id' => $affair->id,
                    'official_bill_id' => $candidate->billNumber === null ? null : $affair->bills()->where('bill_number', $candidate->billNumber)->value('id'),
                    'registration_number' => $candidate->registrationNumber,
                    'subject' => $candidate->subject,
                    'meaning_yes' => $candidate->meaningYes,
                    'meaning_no' => $candidate->meaningNo,
                    // Counted here: OpenParlData counts the president as an abstention.
                    'yes_count' => $count(OfficialDecision::Yes),
                    'no_count' => $count(OfficialDecision::No),
                    'abstain_count' => $count(OfficialDecision::Abstain),
                    'absent_count' => $count(OfficialDecision::Absent, OfficialDecision::Excused, OfficialDecision::Present),
                    'raw' => $candidate->raw,
                    'synced_at' => now(),
                ],
            );

            $rows = [];
            foreach ($decisions as $number => $decision) {
                $rows[] = ['official_vote_id' => $vote->id, 'person_id' => $people[$number], 'decision' => $decision->value];
            }

            Upserter::upsert(OfficialVoting::class, $rows, ['official_vote_id', 'person_id']);
            $vote->votings()->whereNotIn('person_id', array_column($rows, 'person_id'))->delete();

            return $vote;
        });
    }

    /**
     * @return array<int, OfficialDecision> person number => decision
     */
    private function fromOData(OfficialVoteCandidate $candidate): array
    {
        $decisions = [];
        foreach ($this->odata->rowsIn('Voting', 'DE', "IdVote eq {$candidate->sourceId}") as $row) {
            $decisions[(int) $row['PersonNumber']] = $this->decision(fn () => OfficialDecision::fromODataCode((int) $row['Decision']));
        }

        return $decisions;
    }

    /**
     * @return array<int, OfficialDecision> person number => decision
     */
    private function fromOpenParlData(OfficialVoteCandidate $candidate): array
    {
        $decisions = [];
        foreach ($this->openParlData->votesOfVoting((int) $candidate->raw['id']) as $row) {
            // "Council_2_8755_4055": the last part is the person number.
            $number = (int) substr((string) strrchr((string) $row['external_id'], '_'), 1);
            $decisions[$number] = $this->decision(fn () => OfficialDecision::fromOpenParlData((string) $row['vote']));
        }

        return $decisions;
    }

    /**
     * @param  callable(): OfficialDecision  $parse
     */
    private function decision(callable $parse): OfficialDecision
    {
        try {
            return $parse();
        } catch (UnexpectedValueException $e) {
            report($e);

            throw new OfficialVoteImportException(__('results.errors.unknown_code'), previous: $e);
        }
    }
}
