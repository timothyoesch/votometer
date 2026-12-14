<?php

namespace App\Http\Controllers\Tally;

use App\Comments\CommentFeed;
use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\ContactChannel;
use App\Enums\Council;
use App\Enums\Stance;
use App\Http\Controllers\Comments\PersonController;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AffairPresenter;
use App\Http\Presenters\CommentPresenter;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Comment;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\CouncilMembership;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Roster;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioService;
use App\Tally\TallyCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vote page: roster, assessments of the main scenario and the count.
 */
class VoteTallyController extends Controller
{
    public function show(
        Request $request,
        Workspace $workspace,
        Affair $affair,
        Vote $vote,
        ScenarioRoster $scenarios,
        ScenarioService $service,
        Roster $roster,
        TallyCalculator $calculator,
        ?Scenario $scenario = null,
    ): Response {
        Gate::authorize('view', $vote);

        /** @var User $user */
        $user = $request->user();
        $main = $scenarios->mainScenario($vote, $user);

        if ($scenario === null) {
            $scenario = $main;
        } else {
            Gate::authorize('view', $scenario);
            $scenarios->sync($scenario, $vote);
        }
        $day = $vote->roster_date;

        $members = $roster->members($vote->council, $day)->load('person.committeeMemberships');
        $president = $roster->president($vote->council, $day);
        $assessments = Assessment::query()->where('scenario_id', $scenario->id)->get()->keyBy('person_id');

        $memberRows = $members->map(function (CouncilMembership $membership) use ($president, $day) {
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
                'seat' => $membership->seat_number,
                'isPresident' => $president?->person_id === $person->id,
                'portrait' => $person->portrait_path === null ? null : route('portraits.show', $person),
                'portraitSource' => $person->portrait_source_url,
                'committees' => $person->committeeMemberships
                    ->filter(fn (CommitteeMembership $m) => $m->isActiveOn($day))
                    ->pluck('committee_id')->unique()->values()->all(),
            ];
        })->values();

        $onRoster = $assessments->only($members->pluck('person_id')->all());

        return Inertia::render('votes/Show', [
            'affair' => ['id' => $affair->id, 'title' => $affair->title, 'shortNumber' => $affair->short_number],
            'vote' => AffairPresenter::vote($vote),
            'scenario' => [
                'id' => $scenario->id,
                'name' => $scenario->name,
                'isMain' => $scenario->is_main,
                'locked' => $scenario->isLocked(),
                // @phpstan-ignore-next-line nullsafe.neverNull (the locking user may be deleted)
                'lockedBy' => $scenario->isLocked() ? $scenario->lockedBy?->actorName() : null,
                'lockedAt' => $scenario->locked_at?->toIso8601String(),
                'parentName' => $scenario->parent?->name,
                'verification' => $service->verificationState($scenario),
            ],
            'scenarios' => $vote->scenarios()->orderByDesc('is_main')->orderBy('created_at')->get()->map(fn (Scenario $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'isMain' => $s->is_main,
                'locked' => $s->isLocked(),
            ]),
            'members' => $memberRows,
            'assessments' => $assessments->map(fn (Assessment $a) => AssessmentService::payload($a))->values(),
            'tally' => $calculator->forMembers(
                $members->map(fn (CouncilMembership $m) => [
                    'stance' => $onRoster[$m->person_id]->stance ?? Stance::Unknown,
                    'is_president' => $president?->person_id === $m->person_id,
                ]),
                $vote->council->size(),
                $vote->majority_rule,
                $vote->our_position,
            ),
            'seatMap' => $this->seatMap($vote->council),
            // Phase 8: comments on the vote, its scenarios and on persons in this affair.
            'comments' => CommentPresenter::threads(CommentFeed::forVote($vote)->get(), $user, $user->roleIn($workspace)),
            'mentionable' => PersonController::mentionable($workspace),
            // General notes about the members (D-058), for the member dialog only.
            'personNotes' => CommentPresenter::threads(
                CommentFeed::generalNotes(array_values(array_map('intval', $members->pluck('person_id')->all())), $workspace->id)->get(), $user, $user->roleIn($workspace),
            ),
            'owners' => DB::table('affair_member_owners')->where('affair_id', $affair->id)->get(['person_id', 'user_id'])
                ->groupBy('person_id')->map(fn ($rows) => $rows->pluck('user_id')->values()),
            'workspaceMembers' => PersonController::mentionable($workspace),
            'me' => $user->id,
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
                'assess' => Gate::allows('assess', $scenario),
                'createScenario' => Gate::allows('create', [Scenario::class, $vote]),
                'rename' => Gate::allows('update', $scenario),
                'setMain' => Gate::allows('setMain', $scenario),
                'lock' => Gate::allows('lock', $scenario),
                'unlock' => Gate::allows('unlock', $scenario),
                'verify' => Gate::allows('verify', $scenario),
                'delete' => Gate::allows('delete', $scenario),
                'comment' => Gate::allows('create', Comment::class),
                'assignOwners' => Gate::allows('update', $affair),
            ],
        ]);
    }

    /**
     * The static seat skeleton (D-017), filled in the browser.
     *
     * @return array<string, mixed>|null
     */
    private function seatMap(Council $council): ?array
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
