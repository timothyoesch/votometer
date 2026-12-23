<?php

namespace App\Http\Presenters;

use App\Committees\CommitteeVisibility;
use App\Enums\Stance;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Support\LastContacts;
use App\Tally\ScenarioRoster;
use App\Tally\TallyCalculator;
use App\Tally\VoteRosters;
use Illuminate\Support\Facades\DB;

/**
 * The print view of an Entscheid (Phase 12, D-108): the count of one
 * scenario, members by Fraktion with Haltung, Pat*innen and last contact.
 * No comment content.
 */
class VotePrint
{
    public function __construct(
        private readonly VoteRosters $rosters,
        private readonly ScenarioRoster $scenarioRoster,
        private readonly TallyCalculator $calculator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Affair $affair, Vote $vote, ?Scenario $scenario, User $user): array
    {
        $scenario ??= $this->scenarioRoster->mainScenario($vote, $user);
        $roster = $this->rosters->for($vote);
        $stances = Assessment::query()->where('scenario_id', $scenario->id)->where('off_roster', false)->pluck('stance', 'person_id');
        $tally = $this->calculator->forRoster($vote, $roster, $stances);

        $owners = DB::table('affair_member_owners')
            ->join('users', 'users.id', '=', 'affair_member_owners.user_id')
            ->where('affair_member_owners.affair_id', $affair->id)
            ->orderBy('users.name')
            ->get(['affair_member_owners.person_id', 'users.name'])
            ->groupBy('person_id')
            ->map(fn ($rows) => $rows->pluck('name')->all());
        $contacts = LastContacts::for($vote->workspace_id, $roster->personIds(), $vote);
        $absent = Person::query()->whereIn('id', array_values($roster->substitutes))->get()->keyBy('id');

        $groups = $roster->members
            ->groupBy(fn (CouncilMembership $m) => $m->person->parlGroupMemberships->first()?->parlGroup->abbreviation ?? '–')
            ->map(function ($members, string $group) use ($stances, $owners, $contacts, $roster, $absent) {
                $rows = $members->map(function (CouncilMembership $m) use ($stances, $owners, $contacts, $roster, $absent) {
                    $stance = $stances[$m->person_id] ?? Stance::Unknown;

                    return [
                        'name' => trim($m->person->last_name.' '.$m->person->first_name),
                        'canton' => $m->canton?->abbreviation,
                        'party' => $m->person->partyMemberships->first()?->party->abbreviation,
                        'stance' => $stance->value,
                        'stanceLabel' => $stance->label(),
                        // Open and leaning members are the ones to talk to.
                        'highlight' => in_array($stance, [Stance::Unknown, Stance::LeanYes, Stance::LeanNo], true),
                        'owners' => $owners[$m->person_id] ?? [],
                        'lastContact' => ($contacts[$m->person_id] ?? null)?->format('d.m.Y'),
                        'presiding' => $roster->presidingId === $m->person_id,
                        'standsInFor' => isset($roster->substitutes[$m->person_id]) ? $absent->get($roster->substitutes[$m->person_id])?->full_name : null,
                    ];
                })->sortBy('name', SORT_LOCALE_STRING)->values()->all();

                return [
                    'name' => $group,
                    'members' => $rows,
                    'counts' => collect($rows)->countBy('stance')->all(),
                ];
            })
            ->sortByDesc(fn (array $g) => count($g['members']))
            ->values()
            ->all();

        return [
            'affair' => $affair,
            'vote' => $vote,
            'scenario' => $scenario,
            'scenarios' => $vote->scenarios()->orderByDesc('is_main')->orderBy('created_at')->get(['id', 'name', 'is_main']),
            'tally' => $tally,
            'groups' => $groups,
            'committee' => $vote->committee,
            'circles' => CommitteeVisibility::circleNames($vote),
            'stances' => Stance::cases(),
            'printedAt' => now()->format('d.m.Y H:i'),
            'printedBy' => $user->name,
        ];
    }
}
