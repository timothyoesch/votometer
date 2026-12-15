<?php

namespace App\Http\Presenters;

use App\Enums\Stance;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\OfficialVoting;
use App\Models\Scenario;
use App\Models\Vote;
use App\Parliament\Roster;
use App\Tally\ResultComparison;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The official result of a vote, compared with every scenario.
 */
class ResultPresenter
{
    public function __construct(private readonly Roster $roster) {}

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

        // Who took part comes from the result itself; parl group and canton from that day.
        $members = $this->roster->members($vote->council, $official->voted_at ?? $vote->roster_date)->keyBy('person_id');
        $changedLater = AssessmentEvent::query()
            ->whereIn('scenario_id', $scenarios->pluck('id'))->where('created_at', '>', $official->voted_at ?? now())
            ->distinct()->pluck('scenario_id')->flip();
        $currentMatches = $matches($current);
        /** @var Collection<int, Stance> $none */
        $none = new Collection;

        return [
            ...self::summary($vote, $official),
            'votedAt' => $official->voted_at?->toIso8601String(),
            'subject' => $official->subject,
            'meaningYes' => $official->meaning_yes,
            'meaningNo' => $official->meaning_no,
            'source' => $official->source,
            'abstain' => $official->abstain_count,
            'absent' => $official->absent_count,
            'rows' => $votings->map(function (OfficialVoting $v) use ($members, $stances, $current, $currentMatches) {
                /** @var CouncilMembership|null $membership */
                $membership = $members[$v->person_id] ?? null;
                $group = $membership?->person->parlGroupMemberships->first()?->parlGroup;

                return [
                    'personId' => $v->person_id,
                    'name' => trim($v->person->last_name.' '.$v->person->first_name),
                    'canton' => $membership?->canton?->abbreviation,
                    'parlGroup' => $group === null ? null : ['abbreviation' => $group->abbreviation, 'color' => $group->color],
                    'stance' => ($stances[$current->id][$v->person_id] ?? Stance::Unknown)->value,
                    'decision' => $v->decision->value,
                    'match' => $currentMatches[$v->person_id],
                ];
            })->sortBy('name', SORT_LOCALE_STRING)->values(),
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
