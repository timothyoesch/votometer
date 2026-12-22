<?php

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OfficialDecision;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Guests\GuestSession;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Affair;
use App\Models\Assessment;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\OfficialVoting;
use App\Models\Parliament\Person;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioLockedException;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->parliament = FakeParliament::make()->withFormerMembers()->fake();
    SyncParliamentMembersJob::dispatchSync();

    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);

    $this->nr = resultVote(20210426, '21.426', Council::NR, '2024-12-20');
    $this->sr = resultVote(20260042, '26.042', Council::SR, '2026-12-08');
});

function resultVote(int $businessId, string $shortNumber, Council $council, string $day): Vote
{
    $official = OfficialAffair::query()->create(['parl_business_id' => $businessId, 'short_number' => $shortNumber, 'title_de' => "Geschäft {$shortNumber}"]);
    $affair = Affair::factory()->create(['workspace_id' => test()->workspace->id, 'official_affair_id' => $official->id]);

    return Vote::factory()->for_($affair)->create(['council' => $council, 'roster_date' => $day, 'planned_date' => $day, 'our_position' => 'yes']);
}

function resultUrl(string $name, Vote $vote, array $extra = []): string
{
    return route($name, [test()->workspace, $vote->affair_id, $vote, ...$extra]);
}

/** Adds the result to the affair and links it to the vote, in one step. */
function linkResult(Vote $vote, string $sourceId, ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? test()->editor)->post(route('workspaces.affairs.results.store', [test()->workspace, $vote->affair_id]), [
        'council' => $vote->council->value, 'source_id' => $sourceId, 'title' => 'Resultat', 'majority_rule' => 'simple', 'vote_id' => $vote->id,
    ]);
}

function candidatesFor(Vote $vote, ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? test()->editor)
        ->getJson(route('workspaces.affairs.results.candidates', [test()->workspace, $vote->affair_id, 'council' => $vote->council->value, 'vote' => $vote->id]));
}

function personId(int $number): int
{
    return Person::query()->where('person_number', $number)->sole()->id;
}

/** A person who voted like this in the result. */
function voterWith(Vote $vote, OfficialDecision $decision, int $skip = 0): int
{
    return OfficialVoting::query()->where('official_vote_id', $vote->refresh()->result->official_vote_id)
        ->where('decision', $decision)->orderBy('person_id')->skip($skip)->value('person_id');
}

function resultScenario(Vote $vote): Scenario
{
    return app(ScenarioRoster::class)->mainScenario($vote);
}

function assess(Scenario $scenario, array $stances, ?User $by = null): void
{
    app(AssessmentService::class)->apply($scenario, array_map(
        fn (int $person, Stance $stance) => new AssessmentChange($person, $stance), array_keys($stances), $stances,
    ), $by ?? test()->editor);
}

/** The result prop of the vote page. */
function resultProp(Vote $vote, ?Scenario $scenario = null): array
{
    $result = null;
    test()->actingAs(test()->editor)
        ->get($scenario === null ? resultUrl('workspaces.affairs.votes.show', $vote) : resultUrl('workspaces.affairs.votes.scenarios.show', $vote, [$scenario]))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$result) {
            $result = $page->toArray()['props']['result'];
        });

    return $result;
}

describe('finding results', function () {
    it('lists the National Council votes of the affair', function () {
        candidatesFor($this->nr)
            ->assertOk()
            ->assertJsonCount(1, 'candidates')
            ->assertJsonPath('candidates.0.sourceId', '33896')
            // VoteEnd is UTC; 08:05 UTC = 09:05 in Bern.
            ->assertJsonPath('candidates.0.votedAt', '2024-12-20T09:05:34+01:00')
            ->assertJsonPath('candidates.0.meaningYes', 'Antrag der Kommission (Fristverlängerung)');
    });

    it('lists only the Council of States votes for a Council of States vote, in local time', function () {
        $response = candidatesFor($this->sr)->assertOk()
            ->assertJsonCount(6, 'candidates');

        expect($response->json('candidates.0'))->toMatchArray(['sourceId' => 'Council_2_8755', 'subject' => 'Gesamtabstimmung', 'votedAt' => '2026-12-08T12:56:09+01:00']);
    });

    it('puts the votes closest to the planned date first', function () {
        $vote = Vote::factory()->for_($this->sr->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-03', 'planned_date' => '2026-12-03']);
        $row = fn (int $id, string $utc, ?int $bill = null) => ['ID' => $id, 'VoteEnd' => '/Date('.CarbonImmutable::parse($utc)->getTimestampMs().')/', 'BillNumber' => $bill, 'Subject' => "Nr. {$id}"];
        $this->parliament->transform('Vote', fn () => ['d' => ['results' => [$row(1, '2026-12-10 10:00'), $row(2, '2026-12-03 09:00'), $row(3, '2026-12-03 11:00'), $row(4, '2026-12-01 10:00')]]]);

        $ids = candidatesFor($vote)->json('candidates.*.sourceId');
        expect($ids)->toBe(['3', '2', '4', '1']);
    });

    it('says when the source is down', function () {
        $this->parliament->respond('Vote', Http::response('', 400));

        candidatesFor($this->nr)
            ->assertStatus(503)->assertJsonPath('message', __('results.errors.unavailable'));
        linkResult($this->nr, '33896')->assertSessionHasErrors(['source_id' => __('results.errors.unavailable')]);
    });

    it('is for editors, and for affairs from Curia Vista only', function () {
        $viewer = memberOf($this->workspace, WorkspaceRole::Viewer);
        candidatesFor($this->nr, $viewer)->assertForbidden();
        linkResult($this->nr, '33896', $viewer)->assertForbidden();
        $this->delete(resultUrl('workspaces.affairs.votes.result.destroy', $this->nr))->assertForbidden();

        $this->nr->affair->forceFill(['official_affair_id' => null])->save();
        linkResult($this->nr, '33896')->assertForbidden();
    });
});

describe('importing', function () {
    it('imports National Council vote 33896 exactly', function () {
        linkResult($this->nr, '33896')->assertSessionHasNoErrors();

        $official = OfficialVote::query()->sole();
        expect($this->nr->refresh()->result->official_vote_id)->toBe($official->id)
            ->and([$official->yes_count, $official->no_count, $official->abstain_count, $official->absent_count])->toBe([123, 63, 1, 12])
            ->and($official->votings()->count())->toBe(200)
            ->and($official->registration_number)->toBe('30156');

        // Member by member against the recorded rows.
        $stored = $official->votings()->with('person')->get()->mapWithKeys(fn ($v) => [$v->person->person_number => $v->decision]);
        foreach (FakeParliament::rows('votings-vote-33896-de.json') as $row) {
            expect($stored[$row['PersonNumber']])->toBe(OfficialDecision::fromODataCode((int) $row['Decision']));
        }
    });

    it('imports Council of States votes exactly, including Marco Chiesa', function (string $sourceId, string $file, array $counts) {
        linkResult($this->sr, $sourceId)->assertSessionHasNoErrors();

        $official = OfficialVote::query()->sole();
        expect([$official->yes_count, $official->no_count, $official->abstain_count, $official->absent_count])->toBe($counts);

        $stored = $official->votings()->with('person')->get()->mapWithKeys(fn ($v) => [$v->person->person_number => $v->decision]);
        $rows = json_decode((string) file_get_contents(base_path("tests/Fixtures/openparldata/{$file}.json")), true)['data'];
        expect($stored)->toHaveCount(46);
        foreach ($rows as $row) {
            expect($stored[(int) last(explode('_', $row['external_id']))])->toBe(OfficialDecision::fromOpenParlData($row['vote']));
        }
    })->with([
        'all in favour' => ['Council_2_8755', 'votes-of-voting-119690', [41, 0, 0, 4]],
        'contested' => ['Council_2_8751', 'votes-of-voting-119688', [28, 11, 0, 6]],
    ]);

    it('is idempotent and follows corrections once the stored result is older than a day', function () {
        linkResult($this->nr, '33896');
        $this->parliament->transform('Voting', function (array $body) {
            $rows = array_is_list($body['d']) ? $body['d'] : $body['d']['results'];

            return ['d' => ['results' => array_slice($rows, 1)]];
        });

        // Within the reuse window the stored result is used (D-094).
        linkResult($this->nr, '33896')->assertSessionHasNoErrors();
        expect(OfficialVote::query()->count())->toBe(1)->and(OfficialVoting::query()->count())->toBe(200);

        $this->travel(25)->hours();
        linkResult($this->nr, '33896')->assertSessionHasNoErrors();

        expect(OfficialVote::query()->count())->toBe(1)->and(OfficialVoting::query()->count())->toBe(199);
    });

    it('stops instead of skipping what it does not know', function (Closure $change, string $error) {
        $this->parliament->transform('Voting', fn (array $body) => ['d' => ['results' => $change(array_is_list($body['d']) ? $body['d'] : $body['d']['results'])]]);

        linkResult($this->nr, '33896')->assertSessionHasErrors('source_id');

        expect(session('errors')->first('source_id'))->toBe(__("results.errors.{$error}", ['numbers' => 999999]))
            ->and(OfficialVote::query()->count())->toBe(0)
            ->and(Result::query()->count())->toBe(0)
            ->and($this->nr->refresh()->result_id)->toBeNull();
    })->with([
        'unknown code' => [fn (array $rows) => [[...$rows[0], 'Decision' => 99], ...array_slice($rows, 1)], 'unknown_code'],
        'unknown person' => [fn (array $rows) => [[...$rows[0], 'PersonNumber' => 999999], ...array_slice($rows, 1)], 'unknown_people'],
        'no votings yet' => [fn (array $rows) => [], 'no_votings'],
    ]);

    it('refuses results of another affair or council', function () {
        linkResult($this->nr, 'Council_2_8755')->assertSessionHasErrors('source_id');
        linkResult($this->sr, '39169')->assertSessionHasErrors('source_id');
        expect(OfficialVote::query()->count())->toBe(0);
    });
});

describe('comparison', function () {
    it('compares the National Council result with the main scenario', function () {
        // Everyone in line with the result, except three.
        $scenario = resultScenario($this->nr);
        linkResult($this->nr, '33896');
        $surprise = voterWith($this->nr, OfficialDecision::Yes);
        $open = voterWith($this->nr, OfficialDecision::Yes, 1);
        $deviation = voterWith($this->nr, OfficialDecision::Excused);
        $hit = voterWith($this->nr, OfficialDecision::No);
        $this->delete(resultUrl('workspaces.affairs.votes.result.destroy', $this->nr));

        assess($scenario, [$surprise => Stance::No, $deviation => Stance::Yes, $hit => Stance::LeanNo]);
        linkResult($this->nr, '33896');

        $result = resultProp($this->nr);
        $rows = collect($result['rows'])->keyBy('personId');

        expect($result)->toMatchArray(['yes' => 123, 'no' => 63, 'abstain' => 1, 'absent' => 12, 'outcome' => 'accepted', 'forUs' => true, 'source' => 'odata', 'notInCouncil' => 0])
            ->and($rows)->toHaveCount(200)
            ->and($rows[$surprise]['match'])->toBe('surprise')
            ->and($rows[$open]['match'])->toBe('open')
            ->and($rows[$deviation])->toMatchArray(['match' => 'deviation', 'decision' => 'excused', 'stance' => 'yes'])
            ->and($rows[$hit])->toMatchArray(['match' => 'hit', 'decision' => 'no', 'stance' => 'lean_no'])
            ->and($rows->every(fn ($row) => $row['canton'] !== null && $row['name'] !== ''))->toBeTrue()
            ->and($result['scenarios'][0])->toMatchArray(['hits' => 1, 'surprises' => 1, 'deviations' => 1, 'open' => 196, 'notRated' => 1, 'rated' => 3, 'accuracy' => 33])
            // The assessments were entered two years after the vote.
            ->and($result['scenarios'][0]['changedLater'])->toBeTrue();
    });

    it('compares every scenario, and shows the members of the one on screen', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00'));
        $chiesa = personId(4159);
        $main = resultScenario($this->sr);
        assess($main, [$chiesa => Stance::Yes]);
        $other = app(ScenarioService::class)->create($this->sr, 'Pessimistisch', $this->editor, $main);
        assess($other, [$chiesa => Stance::No]);

        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00'));
        linkResult($this->sr, 'Council_2_8755');

        $first = resultProp($this->sr);
        $second = resultProp($this->sr, $other);
        $chiesaIn = fn (array $result) => collect($result['rows'])->firstWhere('personId', $chiesa);

        expect(collect($first['scenarios'])->pluck('accuracy', 'name')->all())->toBe(['Hauptszenario' => 100, 'Pessimistisch' => 0])
            ->and(collect($first['scenarios'])->pluck('changedLater')->all())->toBe([false, false])
            ->and($first['rows'])->toHaveCount(46)
            ->and($chiesaIn($first)['match'])->toBe('hit')
            ->and($chiesaIn($second)['match'])->toBe('surprise')
            ->and($first['scenarios'][1]['expected'])->toMatchArray(['yes' => 0, 'no' => 1]);
    });

    it('needs the majority of all members where that rule applies', function (string $sourceId, MajorityRule $rule, string $outcome) {
        $this->sr->update(['majority_rule' => $rule]);
        linkResult($this->sr, $sourceId);
        OfficialVote::query()->update(['yes_count' => 23, 'no_count' => 10]);

        expect(resultProp($this->sr)['outcome'])->toBe($outcome);
    })->with([
        ['Council_2_8755', MajorityRule::Simple, 'accepted'],
        ['Council_2_8755', MajorityRule::AbsoluteMembers, 'rejected'],
    ]);

    it('shows the result in the list of votes, on the person page and in the hints', function () {
        assess(resultScenario($this->sr), [personId(4159) => Stance::No]);
        linkResult($this->sr, 'Council_2_8755');

        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->sr->affair_id]))
            ->assertInertia(fn ($page) => $page->where('affair.votes.0.result', ['yes' => 41, 'no' => 0, 'outcome' => 'accepted', 'forUs' => true]));

        $this->get(route('workspaces.people.show', [$this->workspace, personId(4159)]))
            ->assertInertia(fn ($page) => $page
                ->has('assessments', 1)
                ->where('assessments.0.decision', 'yes')
                ->where('assessments.0.match', 'surprise')
                ->where('accuracy.surprises', 1)
                ->where('accuracy.accuracy', 0));

        // Nobody assessed this member, but the result tells how they voted.
        $this->get(route('workspaces.people.show', [$this->workspace, personId(4055)]))
            ->assertInertia(fn ($page) => $page->where('assessments.0.stance', 'unknown')->where('assessments.0.decision', 'yes')->where('accuracy.open', 1));
    });

    it('shows results without an Entscheid on the person page, without rating them (D-105)', function () {
        $this->actingAs($this->editor)->post(route('workspaces.affairs.results.store', [$this->workspace, $this->sr->affair_id]), [
            'council' => 'SR', 'source_id' => 'Council_2_8755', 'title' => 'Gesamtabstimmung', 'majority_rule' => 'simple',
        ])->assertSessionHasNoErrors();
        $result = Result::query()->sole();

        $this->get(route('workspaces.people.show', [$this->workspace, personId(4055)]))
            ->assertInertia(fn ($page) => $page
                ->has('assessments', 0)
                ->has('unlinkedResults', 1)
                ->where('unlinkedResults.0.id', $result->id)
                ->where('unlinkedResults.0.title', 'Gesamtabstimmung')
                ->where('unlinkedResults.0.council', 'SR')
                ->where('unlinkedResults.0.decision', 'yes')
                ->where('unlinkedResults.0.affair.id', $this->sr->affair_id)
                ->where('accuracy.rated', 0)
                ->where('accuracy.accuracy', null));

        // Linked, it moves to the Haltungen and is rated as usual.
        assess(resultScenario($this->sr), [personId(4055) => Stance::Yes]);
        $this->put(route('workspaces.affairs.votes.result.update', [$this->workspace, $this->sr->affair_id, $this->sr]), ['result_id' => $result->id])
            ->assertSessionHasNoErrors();

        $this->get(route('workspaces.people.show', [$this->workspace, personId(4055)]))
            ->assertInertia(fn ($page) => $page
                ->has('unlinkedResults', 0)
                ->where('assessments.0.decision', 'yes')
                ->where('accuracy.hits', 1)
                ->where('accuracy.accuracy', 100));

        // Another workspace sees none of it.
        $foreign = Workspace::factory()->create();
        $this->actingAs(memberOf($foreign, WorkspaceRole::Editor))
            ->get(route('workspaces.people.show', [$foreign, personId(4055)]))
            ->assertInertia(fn ($page) => $page->has('unlinkedResults', 0));
    });

    it('keeps results in their workspace', function () {
        linkResult($this->sr, 'Council_2_8755');
        $foreign = Workspace::factory()->create();

        $this->actingAs(memberOf($foreign, WorkspaceRole::Editor))
            ->get(route('workspaces.people.show', [$foreign, personId(4055)]))
            ->assertInertia(fn ($page) => $page->has('assessments', 0)->where('accuracy.accuracy', null));
    });
});

describe('freezing', function () {
    beforeEach(function () {
        $this->main = resultScenario($this->sr);
        $this->other = app(ScenarioService::class)->create($this->sr, 'Variante', $this->editor);
        $this->person = personId(4159);
        linkResult($this->sr, 'Council_2_8755')->assertSessionHasNoErrors();
    });

    it('blocks every change to every scenario', function () {
        foreach ([$this->main, $this->other] as $scenario) {
            $url = fn (string $name) => resultUrl("workspaces.affairs.votes.scenarios.{$name}", $this->sr, [$scenario]);
            $this->postJson($url('assessments.update'), ['changes' => [['person_id' => $this->person, 'stance' => 'yes']]])
                ->assertForbidden()->assertJsonPath('message', __('results.frozen'));
            $this->patch($url('update'), ['name' => 'Neu'])->assertForbidden();
            $this->post($url('lock'))->assertForbidden();
            $this->post($url('unlock'))->assertForbidden();
            $this->post($url('verify'))->assertForbidden();
            $this->post($url('main'))->assertForbidden();
            $this->delete($url('destroy'))->assertForbidden();
        }
        $this->post(resultUrl('workspaces.affairs.votes.scenarios.store', $this->sr), ['name' => 'Dritte'])->assertForbidden();

        expect(Assessment::query()->where('stance', '!=', 'unknown')->count())->toBe(0)
            ->and($this->sr->scenarios()->count())->toBe(2);
    });

    it('blocks them in the services too, for requests that started before the link', function () {
        expect(fn () => assess($this->main->refresh(), [$this->person => Stance::Yes]))->toThrow(ScenarioLockedException::class, __('results.frozen'))
            ->and(fn () => app(ScenarioService::class)->create($this->sr, 'Spät', $this->editor))->toThrow(ValidationException::class);
    });

    it('still takes comments and contacts, but no new stance from them', function () {
        $contact = fn (array $extra = []) => $this->post(route('workspaces.affairs.comments.store', [$this->workspace, $this->sr->affair_id]), [
            'subject_type' => 'person', 'subject_id' => (string) $this->person, 'kind' => 'contact_log', 'contact_date' => '2026-12-11', 'contact_channel' => 'phone',
            'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Gespräch']]]]], ...$extra,
        ]);

        $contact()->assertSessionHasNoErrors();
        $contact(['resulting_stance' => 'yes', 'resulting_vote_id' => $this->sr->id])->assertSessionHasErrors(['resulting_stance' => __('results.frozen')]);
    });

    it('fixes everything about the vote except its text', function () {
        $payload = [
            'council' => 'SR', 'title' => 'Neuer Titel', 'description' => 'Neu', 'kind' => 'gesamt', 'our_position' => 'yes',
            'majority_rule' => 'simple', 'planned_date' => '2026-12-08', 'roster_date' => '2026-12-08', 'official_bill_id' => null,
        ];
        $url = resultUrl('workspaces.affairs.votes.update', $this->sr);
        $changes = ['council' => 'NR', 'kind' => 'eintreten', 'our_position' => 'no', 'majority_rule' => 'absolute_members', 'planned_date' => '2026-12-09', 'roster_date' => '2026-12-01'];

        $this->patch($url, [...$payload, ...$changes])->assertSessionHasErrors(array_fill_keys(array_keys($changes), __('results.vote_fixed')));
        expect($this->sr->refresh()->title)->not->toBe('Neuer Titel');

        $this->patch($url, $payload)->assertSessionHasNoErrors();
        expect($this->sr->refresh()->only(['title', 'description']))->toBe(['title' => 'Neuer Titel', 'description' => 'Neu']);

        // Without the result, everything can be changed again.
        $this->delete(resultUrl('workspaces.affairs.votes.result.destroy', $this->sr));
        $this->patch($url, [...$payload, 'our_position' => 'no'])->assertSessionHasNoErrors();
    });

    it('lifts the freeze when the link is removed, and records both', function () {
        $this->delete(resultUrl('workspaces.affairs.votes.result.destroy', $this->sr))->assertRedirect();

        $this->actingAs($this->editor)->get(resultUrl('workspaces.affairs.votes.show', $this->sr))
            ->assertInertia(fn ($page) => $page->where('result', null)->where('can.assess', true)->where('scenario.locked', false));
        assess($this->main->refresh(), [$this->person => Stance::Yes]);

        expect(Assessment::query()->where('stance', 'yes')->count())->toBe(1)
            ->and(Activity::query()->whereIn('description', ['vote.result_linked', 'vote.result_unlinked'])->orderBy('id')->pluck('description')->all())
            ->toBe(['vote.result_linked', 'vote.result_unlinked']);
    });

    it('keeps a lock set before the result', function () {
        $this->delete(resultUrl('workspaces.affairs.votes.result.destroy', $this->sr));
        app(ScenarioService::class)->lock($this->other->refresh(), $this->editor);
        linkResult($this->sr, 'Council_2_8755');
        $this->delete(resultUrl('workspaces.affairs.votes.result.destroy', $this->sr));

        expect($this->other->refresh()->isLocked())->toBeTrue()->and($this->main->refresh()->isLocked())->toBeFalse();
    });
});

it('shows guests the result of every scenario, but not the link', function () {
    linkResult($this->sr, 'Council_2_8755');
    $link = InviteLink::factory()->forAffair($this->sr->affair)->create(['created_by' => $this->editor->id]);
    $browser = str_repeat('b', 48);
    Guest::factory()->through($link)->withSession($browser)->create();
    auth()->logout();

    $this->withCookie(GuestSession::COOKIE, $browser)
        ->get(route('guest.votes.show', [$this->sr->affair_id, $this->sr]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('result.yes', 41)->has('result.scenarios', 1)->where('can.linkResult', false)->where('can.assess', false));
});
