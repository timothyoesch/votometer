<?php

namespace App\Http\Presenters;

use App\Enums\Council;
use App\Enums\Stance;
use App\Http\Presenters\Public\ResultViews;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\OfficialVoting;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\Vote;
use App\Parliament\Roster;
use App\Tally\ResultComparison;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The official result of a vote, compared with every scenario.
 */
class ResultPresenter
{
    public function __construct(
        private readonly Roster $roster,
        private readonly ResultViews $resultViews,
    ) {}

    /**
     * @param  Collection<int, Scenario>  $scenarios  all scenarios of the vote
     * @param  callable(Collection<int, Stance>): array<string, mixed>  $tally  the count for stances by person
     * @param  list<int>  $rosterIds  members on the vote's roster day
     * @return array<string, mixed>
     */
    public function props(Vote $vote, OfficialVote $official, Scenario $current, Collection $scenarios, callable $tally, array $rosterIds): array
    {
        $votings = $official->votings()->with('person')->get();

        /** @var Collection<string, Collection<int, Stance>> $stances scenario => person => stance */
        $stances = Assessment::query()->whereIn('scenario_id', $scenarios->pluck('id'))->get(['scenario_id', 'person_id', 'stance'])
            ->groupBy('scenario_id')->map(fn (Collection $rows) => $rows->pluck('stance', 'person_id'));

        $matches = fn (Scenario $s): Collection => $votings->mapWithKeys(fn (OfficialVoting $v) => [
            $v->person_id => ResultComparison::match($stances[$s->id][$v->person_id] ?? Stance::Unknown, $v->decision),
        ]);

        $changedLater = AssessmentEvent::query()
            ->whereIn('scenario_id', $scenarios->pluck('id'))->where('created_at', '>', $official->voted_at ?? now())
            ->distinct()->pluck('scenario_id')->flip();
        $currentMatches = $matches($current);
        /** @var Collection<int, Stance> $none */
        $none = new Collection;

        return [
            ...self::summary($vote, $official),
            'id' => $vote->result_id,
            'votedAt' => $official->voted_at?->toIso8601String(),
            'subject' => $official->subject,
            'meaningYes' => $official->meaning_yes,
            'meaningNo' => $official->meaning_no,
            'source' => $official->source,
            'abstain' => $official->abstain_count,
            'absent' => $official->absent_count,
            'rows' => $this->rows($votings, $vote->council, $official->voted_at ?? $vote->roster_date)->map(fn (array $row) => [
                ...$row,
                'stance' => ($stances[$current->id][$row['personId']] ?? Stance::Unknown)->value,
                'match' => $currentMatches[$row['personId']],
            ]),
            // On the roster day, but not (or no longer) in the council when the vote took place.
            'notInCouncil' => count(array_diff($rosterIds, $votings->pluck('person_id')->all())),
            'scenarios' => $scenarios->map(fn (Scenario $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'isMain' => $s->is_main,
                ...ResultComparison::summary($matches($s)),
                'expected' => Arr::only($tally($stances[$s->id] ?? $none)['expected'], ['yes', 'no', 'result']),
                // Entered or copied after the vote: no real forecast.
                'changedLater' => $changedLater->has($s->id) || ($official->voted_at !== null && $s->created_at?->greaterThan($official->voted_at)),
            ])->values(),
        ];
    }

    /**
     * How every member voted, by name. Who took part comes from the result
     * itself; parl group and canton from that day.
     *
     * @param  Collection<int, OfficialVoting>  $votings  with person
     * @return Collection<int, array{personId: int, name: string, canton: string|null, parlGroup: array{abbreviation: string, color: string}|null, decision: string}>
     */
    public function rows(Collection $votings, Council $council, CarbonInterface $day): Collection
    {
        $members = $this->roster->members($council, $day)->keyBy('person_id');

        return $votings->toBase()->map(function (OfficialVoting $v) use ($members) {
            /** @var CouncilMembership|null $membership */
            $membership = $members[$v->person_id] ?? null;
            $group = $membership?->person->parlGroupMemberships->first()?->parlGroup;

            return [
                'personId' => $v->person_id,
                'name' => trim($v->person->last_name.' '.$v->person->first_name),
                'canton' => $membership?->canton?->abbreviation,
                'parlGroup' => $group === null ? null : ['abbreviation' => $group->abbreviation, 'color' => $group->color],
                'decision' => $v->decision->value,
            ];
        })->sortBy('name', SORT_LOCALE_STRING)->values();
    }

    /**
     * The views of a result (D-097); shared with the public pages (D-109).
     *
     * @param  callable(Person): (string|null)  $portrait
     * @return array{members: list<array<string, mixed>>, committees: list<array{id: int, name: string, title: string}>, seatMap: array<string, mixed>|null}
     */
    public function views(OfficialVote $official, callable $portrait): array
    {
        return $this->resultViews->views($official, $portrait);
    }

    /**
     * A result on its own, for lists.
     *
     * @return array<string, mixed>
     */
    public static function item(Result $result, Affair $affair): array
    {
        $official = $result->officialVote;

        return [
            'id' => $result->id,
            'title' => $result->title,
            'council' => $official->council->value,
            // As in the Amtliches Bulletin.
            'reference' => $official->registration_number === null ? null : "{$affair->short_number}/{$official->registration_number}",
            'votedAt' => $official->voted_at?->toIso8601String(),
            'yes' => (int) $official->yes_count,
            'no' => (int) $official->no_count,
            'outcome' => $official->outcome($result->majority_rule),
            'majorityRule' => $result->majority_rule->value,
            'majorityRuleLabel' => $result->majority_rule->label(),
        ];
    }

    /**
     * Count and outcome, also for the list of votes.
     *
     * @return array{yes: int, no: int, outcome: string, forUs: bool|null}
     */
    public static function summary(Vote $vote, OfficialVote $official): array
    {
        $outcome = $official->outcome($vote->majority_rule);

        return [
            'yes' => (int) $official->yes_count,
            'no' => (int) $official->no_count,
            'outcome' => $outcome,
            'forUs' => $outcome === 'tie' ? null : ($outcome === 'accepted') === ($vote->our_position->value === 'yes'),
        ];
    }
}
