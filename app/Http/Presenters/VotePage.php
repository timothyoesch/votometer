<?php

namespace App\Http\Presenters;

use App\Comments\CommentFeed;
use App\Contracts\Actor;
use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\ContactChannel;
use App\Enums\Council;
use App\Enums\Stance;
use App\Http\Controllers\Comments\PersonController;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Comment;
use App\Models\Guest;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Roster;
use App\Parliament\SeatHistory;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use App\Tally\TallyCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Everything the vote page shows: roster, assessments of one scenario and
 * the count. Used for members and, reduced to their affair, for guests (D-071).
 */
class VotePage
{
    public function __construct(
        private readonly ScenarioRoster $scenarioRoster,
        private readonly ScenarioPresenter $scenarios,
        private readonly Roster $roster,
        private readonly TallyCalculator $calculator,
        private readonly ResultPresenter $results,
        private readonly SeatHistory $seatHistory,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Workspace $workspace, Affair $affair, Vote $vote, Actor $actor, ?Scenario $scenario = null): array
    {
        $guest = $actor instanceof Guest;
        $role = $actor instanceof User ? $actor->roleIn($workspace) : null;
        $gate = Gate::forUser($actor);
        $main = $this->scenarioRoster->mainScenario($vote, $actor instanceof User ? $actor : null);

        if ($scenario === null) {
            $scenario = $main;
        } else {
            $this->scenarioRoster->sync($scenario, $vote);
        }

        $day = $vote->roster_date;

        $members = $this->roster->members($vote->council, $day)->load('person.committeeMemberships');
        $president = $this->roster->president($vote->council, $day);
        // On the roster day (D-097).
        $seats = $this->seatHistory->on($vote->council, $day);
        $assessments = Assessment::query()->where('scenario_id', $scenario->id)->get()->keyBy('person_id');

        $memberRows = $members->map(function (CouncilMembership $membership) use ($president, $day, $affair, $guest, $seats) {
            $person = $membership->person;
            $group = $person->parlGroupMemberships->first()?->parlGroup;

            return [
                'id' => $person->id,
                'name' => $person->full_name,
                'firstName' => $person->first_name,
                'lastName' => $person->last_name,
                'canton' => $membership->canton?->abbreviation,
                'parlGroup' => $group === null ? null : ['id' => $group->id, 'abbreviation' => $group->abbreviation, 'name' => $group->name_de, 'color' => $group->color],
                'party' => $person->partyMemberships->first()?->party->abbreviation,
                'gender' => $person->gender,
                'language' => $person->language,
                'seat' => $seats[$person->id] ?? null,
                'isPresident' => $president?->person_id === $person->id,
                'portrait' => self::portrait($person, $affair, $guest),
                'portraitSource' => $person->portrait_source_url,
                'committees' => $person->committeeMemberships
                    ->filter(fn (CommitteeMembership $m) => $m->isActiveOn($day))
                    ->pluck('committee_id')->unique()->values()->all(),
            ];
        })->values();

        $tally = fn (Collection $stances): array => $this->calculator->forRoster($vote, $members, $president?->person_id, $stances);

        $scenarios = $vote->scenarios()->orderByDesc('is_main')->orderBy('created_at')->get()
            ->each(fn (Scenario $s) => $s->setRelation('vote', $vote));

        return [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'vote' => AffairPresenter::vote($vote),
            'scenario' => $this->scenarios->detail($scenario),
            'scenarios' => $scenarios->map(fn (Scenario $s) => ScenarioPresenter::summary($s)),
            'members' => $memberRows,
            'assessments' => $assessments->map(fn (Assessment $a) => AssessmentService::payload($a))->values(),
            'tally' => $tally($assessments->map(fn (Assessment $a) => $a->stance)),
            // The official result compared with every scenario (Phase 6).
            'result' => $vote->result === null ? null : $this->results->props(
                $vote, $vote->result->officialVote, $scenario, $scenarios, $tally, array_values($members->pluck('person_id')->all()),
            ),
            // To choose from when linking one.
            'results' => $gate->allows('linkResult', $vote) ? $this->availableResults($affair, $vote->council) : [],
            'seatMap' => self::seatMap($vote->council),
            // Phase 8: comments on the vote, its scenarios and on persons in this affair.
            'comments' => CommentPresenter::threads(CommentFeed::forVote($vote)->get(), $actor, $role),
            // Guests can't mention people (D-071).
            'mentionable' => $guest ? [] : PersonController::mentionable($workspace),
            // General notes about the members (D-058), for the member dialog only; never for guests.
            'personNotes' => $guest ? [] : CommentPresenter::threads(
                CommentFeed::generalNotes(array_values(array_map('intval', $members->pluck('person_id')->all())), $workspace->id)->get(), $actor, $role,
            ),
            'owners' => DB::table('affair_member_owners')->where('affair_id', $affair->id)->get(['person_id', 'user_id'])
                ->groupBy('person_id')->map(fn ($rows) => $rows->pluck('user_id')->values()),
            // Guests get the names of the Pat*innen in this affair, not all members.
            'workspaceMembers' => $guest ? $this->ownerNames($affair) : PersonController::mentionable($workspace),
            'me' => $actor instanceof User ? $actor->id : null,
            'committees' => CommitteeMembership::query()
                ->whereIn('person_id', $members->pluck('person_id'))
                ->with('committee:id,abbreviation,name_de')
                ->get()
                ->filter(fn (CommitteeMembership $m) => $m->isActiveOn($day))
                ->pluck('committee')->unique('id')->sortBy('abbreviation')
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->abbreviation ?? $c->name_de, 'title' => $c->name_de])
                ->values(),
            'options' => [
                'stances' => Stance::options(),
                'channels' => ContactChannel::options(),
                'confidence' => Confidence::options(),
                'sources' => AssessmentSource::options(),
                'languages' => __('parliament.people.languages'),
            ],
            'can' => [
                'assess' => $gate->allows('assess', $scenario),
                'createScenario' => $gate->allows('create', [Scenario::class, $vote]),
                ...ScenarioPresenter::permissions($scenario, $actor),
                'comment' => $gate->allows('create', [Comment::class, $affair]),
                'linkResult' => $gate->allows('linkResult', $vote),
                'assignOwners' => $gate->allows('update', $affair),
            ],
        ];
    }

    /**
     * The affair's results in this council, the newest first.
     *
     * @return list<array<string, mixed>>
     */
    private function availableResults(Affair $affair, Council $council): array
    {
        return array_values($affair->results()->with('officialVote')->get()
            ->filter(fn (Result $r) => $r->officialVote->council === $council)
            ->sortByDesc(fn (Result $r) => $r->officialVote->voted_at)
            ->map(fn (Result $r) => ResultPresenter::item($r, $affair))->all());
    }

    public static function portrait(Person $person, Affair $affair, bool $guest): ?string
    {
        if ($person->portrait_path === null) {
            return null;
        }

        return $guest ? route('guest.portraits.show', [$affair, $person]) : route('portraits.show', $person);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function ownerNames(Affair $affair): array
    {
        return array_values(User::query()
            ->whereIn('id', DB::table('affair_member_owners')->where('affair_id', $affair->id)->select('user_id'))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->all());
    }

    /**
     * The static seat skeleton (D-017), filled in the browser.
     *
     * @return array<string, mixed>|null
     */
    public static function seatMap(Council $council): ?array
    {
        $path = resource_path('seat-maps/'.strtolower($council->value).'.json');

        if (! is_file($path)) {
            return null;
        }

        /** @var array<string, mixed> $map */
        $map = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return ['viewBox' => $map['viewBox'], 'seats' => $map['seats']];
    }
}
