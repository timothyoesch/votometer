<?php

namespace App\Http\Presenters;

use App\Contracts\Actor;
use App\Enums\Stance;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Parliament\CouncilMembership;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Parliament\Roster;
use App\Tally\ScenarioRoster;
use App\Tally\TallyCalculator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * All scenarios of a vote side by side, and the members on whom the chosen
 * ones differ (D-080).
 */
class ScenarioListPage
{
    /** More columns don't fit on a screen. */
    public const int MAX_COMPARED = 4;

    public function __construct(
        private readonly Roster $roster,
        private readonly ScenarioRoster $scenarioRoster,
        private readonly ScenarioPresenter $presenter,
        private readonly TallyCalculator $calculator,
    ) {}

    /**
     * @param  list<string>  $compare  scenario ids from the URL; others are ignored
     * @return array<string, mixed>
     */
    public function props(Affair $affair, Vote $vote, Actor $actor, array $compare): array
    {
        $this->scenarioRoster->mainScenario($vote, $actor instanceof User ? $actor : null);

        $members = $this->roster->members($vote->council, $vote->roster_date);
        $presidentId = $this->roster->president($vote->council, $vote->roster_date)?->person_id;
        $scenarios = $vote->scenarios()->orderByDesc('is_main')->orderBy('created_at')->get()
            ->each(fn (Scenario $s) => $s->setRelation('vote', $vote));
        $ids = $scenarios->pluck('id');

        /** @var Collection<string, Collection<int, Stance>> $stances scenario => person => stance */
        $stances = Assessment::query()->whereIn('scenario_id', $ids)->get(['scenario_id', 'person_id', 'stance'])
            ->groupBy('scenario_id')->map(fn (Collection $rows) => $rows->pluck('stance', 'person_id'));
        /** @var Collection<int, Stance> $none */
        $none = new Collection;

        $last = AssessmentEvent::query()->whereIn('id', AssessmentEvent::query()
            ->whereIn('scenario_id', $ids)->selectRaw('max(id)')->groupBy('scenario_id'))
            ->with('actor')->get()->keyBy('scenario_id');

        $compared = array_values($scenarios->whereIn('id', $compare)->take(self::MAX_COMPARED)->all());

        return [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'vote' => AffairPresenter::vote($vote),
            'scenarios' => $scenarios->map(function (Scenario $s) use ($vote, $actor, $members, $presidentId, $stances, $none, $last) {
                $tally = $this->calculator->forRoster($vote, $members, $presidentId, $stances[$s->id] ?? $none);
                $event = $last[$s->id] ?? null;
                $by = $event?->actor;

                return [
                    ...$this->presenter->detail($s),
                    'expected' => $tally['expected'],
                    'open' => $tally['headline']['open'],
                    'createdAt' => $s->created_at?->toIso8601String(),
                    // Last change of an assessment, not of the name or the lock.
                    'changedAt' => $event?->created_at->toIso8601String(),
                    'changedBy' => $by instanceof Actor ? $by->actorName() : null,
                    'can' => ScenarioPresenter::permissions($s, $actor),
                ];
            }),
            'compare' => array_map(fn (Scenario $s) => $s->id, $compared),
            'differences' => count($compared) < 2 ? [] : $this->differences($members, $compared, $stances),
            'maxCompared' => self::MAX_COMPARED,
            'canCreate' => Gate::forUser($actor)->allows('create', [Scenario::class, $vote]),
        ];
    }

    /**
     * @param  Collection<int, CouncilMembership>  $members
     * @param  list<Scenario>  $scenarios
     * @param  Collection<string, Collection<int, Stance>>  $stances
     * @return list<array{personId: int, name: string, canton: string|null, parlGroup: array{abbreviation: string, color: string}|null, stances: list<string>}>
     */
    private function differences(Collection $members, array $scenarios, Collection $stances): array
    {
        $rows = [];

        foreach ($members as $membership) {
            $row = array_map(fn (Scenario $s) => ($stances[$s->id][$membership->person_id] ?? Stance::Unknown)->value, $scenarios);

            if (count(array_unique($row)) < 2) {
                continue;
            }

            $group = $membership->person->parlGroupMemberships->first()?->parlGroup;
            $rows[] = [
                'personId' => $membership->person_id,
                'name' => trim($membership->person->last_name.' '.$membership->person->first_name),
                'canton' => $membership->canton?->abbreviation,
                'parlGroup' => $group === null ? null : ['abbreviation' => $group->abbreviation, 'color' => $group->color],
                'stances' => $row,
            ];
        }

        return array_values(Arr::sort($rows, fn (array $row) => $row['name']));
    }
}
