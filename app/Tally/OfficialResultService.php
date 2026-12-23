<?php

namespace App\Tally;

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\VoteStatus;
use App\Models\Affair;
use App\Models\Parliament\OfficialVote;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Parliament\Import\OfficialVoteCandidate;
use App\Parliament\Import\OfficialVoteFinder;
use App\Parliament\Import\OfficialVoteImporter;
use App\Parliament\Import\OfficialVoteImportException;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Official results of an affair (D-082): add from the source, edit, delete,
 * and link to a vote. While linked, the vote and all its scenarios are frozen
 * (Vote::hasResult), so the expectations stay as they were.
 */
class OfficialResultService
{
    public function __construct(
        private readonly OfficialVoteFinder $finder,
        private readonly OfficialVoteImporter $importer,
        private readonly ScenarioRoster $roster,
    ) {}

    /**
     * Adding a result again takes over corrections of the source (D-078);
     * its title and majority rule stay.
     *
     * @param  string|null  $title  null: what the source calls it
     *
     * @throws OfficialVoteImportException when the result can't be used
     * @throws \RuntimeException when the source can't be reached
     */
    public function add(Affair $affair, Council $council, string $sourceId, User $by, ?string $title = null, MajorityRule $rule = MajorityRule::Simple): Result
    {
        $official = $affair->officialAffair;
        $candidate = $official === null ? null
            : collect($this->finder->forAffair($official, $council))->firstWhere('sourceId', $sourceId);

        // Only results of this affair and council.
        if ($official === null || $candidate === null) {
            throw new OfficialVoteImportException(__('results.errors.not_found'));
        }

        $imported = $this->importer->import($candidate, $official);

        return DB::transaction(fn () => $this->attach($affair, $candidate, $imported, $by, $title, $rule));
    }

    /**
     * Adds a stored official vote to the affair. Runs inside the caller's
     * transaction; an affair that has it already keeps its result.
     */
    public function attach(Affair $affair, OfficialVoteCandidate $candidate, OfficialVote $imported, User $by, ?string $title = null, MajorityRule $rule = MajorityRule::Simple): Result
    {
        // Two people adding the same result at once get the same one.
        Affair::query()->whereKey($affair->id)->lockForUpdate()->firstOrFail();
        $existing = $affair->results()->where('official_vote_id', $imported->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        $result = new Result(['title' => $title ?? self::defaultTitle($candidate), 'majority_rule' => $rule]);
        $result->workspace_id = $affair->workspace_id;
        $result->affair_id = $affair->id;
        $result->official_vote_id = $imported->id;
        $result->created_by = $by->id;
        $result->save();

        Audit::log('result.added', $result, ['affair_id' => $affair->id, 'source' => $imported->source, 'source_id' => $imported->source_id], $by);

        return $result;
    }

    /**
     * Many official votes have no subject, only what Ja means.
     */
    public static function defaultTitle(OfficialVoteCandidate $candidate): string
    {
        $title = $candidate->subject ?? $candidate->meaningYes ?? __('results.untitled', ['number' => $candidate->registrationNumber ?? $candidate->sourceId]);

        return mb_substr(Str::squish($title), 0, 255);
    }

    /**
     * The sources don't say which majority was needed, but name the cases that
     * need the majority of all members (Art. 159 Abs. 3 BV): the spending
     * brake and urgency. Subjects come in German or French. Only a suggestion.
     */
    public static function suggestedRule(OfficialVoteCandidate $candidate): MajorityRule
    {
        $text = "{$candidate->subject} {$candidate->meaningYes}";

        return preg_match('/Ausgabenbremse|frein aux d[ée]penses|Dringlichkeitsklausel|clause d.urgence|absolutes Mehr/iu', $text) === 1
            ? MajorityRule::AbsoluteMembers
            : MajorityRule::Simple;
    }

    public function update(Result $result, string $title, MajorityRule $rule, User $by): void
    {
        $result->fill(['title' => trim($title), 'majority_rule' => $rule]);

        if ($result->isDirty()) {
            $result->save();
            Audit::log('result.updated', $result, [], $by);
        }
    }

    /**
     * @throws ValidationException while a vote is compared with it
     */
    public function delete(Result $result, User $by): void
    {
        DB::transaction(function () use ($result, $by) {
            // link() locks the result too, so no vote gets it in the meantime.
            Result::query()->whereKey($result->id)->lockForUpdate()->firstOrFail();

            if ($result->votes()->exists()) {
                throw ValidationException::withMessages(['result' => __('results.in_use')]);
            }

            $result->moveToTrash($by);
        });

        Audit::log('result.deleted', $result, ['title' => $result->title], $by);
    }

    /**
     * @throws ValidationException when the result is of another affair or council
     */
    public function link(Vote $vote, Result $result, User $by): void
    {
        // A roll call of a council never belongs to a Kommissions-Entscheid (D-103).
        if ($vote->isCommitteeDecided()) {
            throw new LogicException('A Kommissions-Entscheid has no roll call.');
        }

        // Bring all scenarios up to date once more; from now on they stay as they are.
        $this->roster->mainScenario($vote, $by);
        foreach ($vote->scenarios()->get() as $scenario) {
            $this->roster->sync($scenario, $vote);
        }

        DB::transaction(function () use ($vote, $result) {
            // Wait for changes in progress: creating a scenario locks the vote,
            // changing an assessment locks its scenario.
            $locked = Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();
            Scenario::query()->where('vote_id', $vote->id)->orderBy('id')->lockForUpdate()->get();
            $available = Result::query()->whereKey($result->id)->lockForUpdate()->first();

            if ($available === null || $available->affair_id !== $locked->affair_id || $available->officialVote->council !== $locked->council) {
                throw ValidationException::withMessages(['result_id' => __('results.errors.not_found')]);
            }

            // A result means the Entscheid was taken (D-101).
            $locked->forceFill(['result_id' => $available->id, 'status' => VoteStatus::Entschieden])->save();
        });
        $vote->refresh();

        Audit::log('vote.result_linked', $vote, ['result_id' => $result->id, 'official_vote_id' => $result->official_vote_id], $by);
    }

    /**
     * The result stays in the affair.
     */
    public function unlink(Vote $vote, User $by): void
    {
        $previous = $vote->result_id;
        // Back to where it stood before the decision (D-101).
        $status = $vote->isAntrag() && $vote->submitted_on !== null ? VoteStatus::Eingereicht : VoteStatus::Geplant;
        Vote::query()->whereKey($vote->id)->update(['result_id' => null, 'status' => $status->value]);
        $vote->refresh();

        Audit::log('vote.result_unlinked', $vote, ['result_id' => $previous], $by);
    }
}
