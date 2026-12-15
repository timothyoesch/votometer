<?php

namespace App\Http\Presenters;

use App\Contracts\Actor;
use App\Enums\Stance;
use App\Models\Affair;
use App\Models\User;
use App\Models\Vote;
use App\Parliament\Roster;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioSourceSearch;

/**
 * Page data of «Neues Szenario»: what a scenario can start from, with the
 * stances this vote's members would get (D-079).
 */
class CreateScenarioPage
{
    public function __construct(
        private readonly Roster $roster,
        private readonly ScenarioRoster $scenarioRoster,
        private readonly ScenarioSourceSearch $sources,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Affair $affair, Vote $vote, Actor $actor, ?string $from): array
    {
        $this->scenarioRoster->mainScenario($vote, $actor instanceof User ? $actor : null);
        $members = $this->roster->members($vote->council, $vote->roster_date);

        return [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'vote' => AffairPresenter::vote($vote),
            ...$this->sources->search($vote, $actor, array_values($members->pluck('person_id')->all()), include: $from),
            'from' => $from,
            'memberCount' => $members->count(),
            'parlGroups' => $members
                ->map(fn ($m) => $m->person->parlGroupMemberships->first()?->parlGroup)->filter()
                ->unique('id')->sortBy('abbreviation')
                ->map(fn ($group) => ['id' => $group->id, 'abbreviation' => $group->abbreviation])->values(),
            'stances' => Stance::options(),
        ];
    }
}
