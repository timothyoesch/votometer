<?php

use App\Enums\Council;
use App\Enums\OfficialDecision;
use App\Enums\OurPosition;
use App\Enums\Stance;
use App\Enums\WorkspaceRole;
use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\OfficialVote;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use App\Tally\ScenarioSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->affair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->vote = Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-12', 'our_position' => OurPosition::Yes]);

    $canton = Canton::query()->create(['parl_number' => 1, 'abbreviation' => 'ZH', 'name_de' => 'Zürich']);
    $member = fn (array $extra = []) => CouncilMembership::factory()->create(['council' => Council::NR, 'canton_id' => $canton->id, ...$extra])->person_id;
    $this->people = [$member(), $member(), $member(), $member(), $member()];
    // In the council for the other vote, but not any more.
    $this->former = $member(['start_date' => '2023-12-04', 'end_date' => '2026-06-30']);

    $this->otherAffair = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->other = Vote::factory()->for_($this->otherAffair)->create(['council' => Council::NR, 'roster_date' => '2026-06-01', 'our_position' => OurPosition::No]);
    $this->source = app(ScenarioRoster::class)->mainScenario($this->other);
    $stances = [Stance::Yes, Stance::LeanNo, Stance::Abstain, Stance::Absent];
    app(AssessmentService::class)->apply($this->source, [
        ...array_map(fn (int $i) => new AssessmentChange($this->people[$i], $stances[$i], 'high', 'direct_contact', 'Vertraulich'), array_keys($stances)),
        new AssessmentChange($this->former, Stance::Yes),
    ], $this->editor);
});

function linkInventedResult(Vote $vote): Result
{
    $official = OfficialVote::query()->create(['council' => $vote->council, 'source' => 'odata', 'source_id' => '1', 'voted_at' => '2026-06-01 10:00', 'yes_count' => 2, 'no_count' => 1]);
    foreach ([OfficialDecision::Yes, OfficialDecision::No, OfficialDecision::Abstain, OfficialDecision::Excused, OfficialDecision::President] as $i => $decision) {
        $official->votings()->create(['person_id' => test()->people[$i], 'decision' => $decision]);
    }
    $official->votings()->create(['person_id' => test()->former, 'decision' => OfficialDecision::Yes]);

    $result = new Result(['title' => 'Eintreten', 'majority_rule' => 'simple']);
    $result->forceFill(['workspace_id' => $vote->workspace_id, 'affair_id' => $vote->affair_id, 'official_vote_id' => $official->id])->save();
    $vote->forceFill(['result_id' => $result->id])->save();

    return $result;
}

function createFrom(array $data): TestResponse
{
    return test()->actingAs(test()->editor)->post(route('workspaces.affairs.votes.scenarios.store', [test()->workspace, test()->affair, test()->vote]), ['name' => 'Neu', ...$data]);
}

/** @return list<string> stances of the new scenario, in the order of the people */
function newStances(): array
{
    $rows = Scenario::query()->where('name', 'Neu')->sole()->assessments()->get()->keyBy('person_id');
    expect($rows)->toHaveCount(5);

    return array_map(fn (int $id) => $rows[$id]->stance->value, test()->people);
}

it('takes stances from a scenario of another vote, without notes', function () {
    createFrom(['from_scenario' => $this->source->id])->assertSessionHasNoErrors();

    expect(newStances())->toBe(['yes', 'lean_no', 'abstain', 'unknown', 'unknown']);
    $scenario = Scenario::query()->where('name', 'Neu')->sole();
    expect($scenario->assessments()->whereNotNull('note')->orWhereNotNull('confidence')->where('scenario_id', $scenario->id)->count())->toBe(0)
        ->and($scenario->parent_scenario_id)->toBeNull()
        ->and($this->source->assessments()->where('person_id', $this->people[0])->value('stance'))->toBe(Stance::Yes);
});

it('swaps Ja and Nein on request', function () {
    createFrom(['from_scenario' => $this->source->id, 'swap' => true])->assertSessionHasNoErrors();

    expect(newStances())->toBe(['no', 'lean_yes', 'abstain', 'unknown', 'unknown']);
});

it('takes real votes as leanings, with their source', function () {
    $result = linkInventedResult($this->other);
    createFrom(['from_result' => $result->id])->assertSessionHasNoErrors();

    expect(newStances())->toBe(['lean_yes', 'lean_no', 'abstain', 'unknown', 'unknown'])
        ->and(Scenario::query()->where('name', 'Neu')->sole()->assessments()->where('source', 'history')->count())->toBe(3);
});

it('maps every decision and stance', function () {
    expect(array_map(fn ($d) => ScenarioSource::fromDecision($d)->value, OfficialDecision::cases()))->toHaveCount(8)
        ->and(array_map(fn ($s) => ScenarioSource::opposite(ScenarioSource::opposite($s)), Stance::cases()))->toBe(Stance::cases());
});

it('offers the sources with what they would give', function () {
    linkInventedResult($this->other);
    $sr = Vote::factory()->for_($this->affair)->create(['council' => Council::SR, 'roster_date' => '2026-12-12']);
    app(ScenarioRoster::class)->mainScenario($sr);

    $this->actingAs($this->editor)
        ->get(route('workspaces.affairs.votes.scenarios.create', [$this->workspace, $this->affair, $this->vote, 'from' => 'x']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('votes/CreateScenario')
            ->where('memberCount', 5)
            ->has('sources', 3)
            ->where('sources.0.scope', 'vote')
            ->where('sources.0.counts', ['unknown' => 5])
            ->where('sources.1.type', 'result')
            ->where('sources.1.scope', 'workspace')
            ->where('sources.1.swap', true)
            // The member who left is not counted.
            ->where('sources.1.counts', ['abstain' => 1, 'lean_no' => 1, 'lean_yes' => 1, 'unknown' => 2])
            ->where('sources.2.id', $this->source->id)
            ->where('sources.2.counts', ['abstain' => 1, 'lean_no' => 1, 'yes' => 1, 'unknown' => 2]));
});

it('refuses other councils, other workspaces and votes without a result', function () {
    $foreign = app(ScenarioRoster::class)->mainScenario(Vote::factory()->for_(Affair::factory()->create(['workspace_id' => Workspace::factory()->create()->id]))->create(['council' => Council::NR]));
    $sr = Vote::factory()->for_($this->affair)->create(['council' => Council::SR]);
    $srScenario = app(ScenarioRoster::class)->mainScenario($sr);

    createFrom(['from_scenario' => $foreign->id])->assertSessionHasErrors('from_scenario');
    createFrom(['from_scenario' => $srScenario->id])->assertSessionHasErrors('from_scenario');
    createFrom(['from_result' => $this->other->id])->assertSessionHasErrors('from_result');
    createFrom(['from_result' => $foreign->vote_id])->assertSessionHasErrors('from_result');
    $result = linkInventedResult($this->other);
    createFrom(['from_result' => $result->id, 'from_scenario' => $this->source->id])->assertSessionHasErrors();

    expect(Scenario::query()->where('name', 'Neu')->exists())->toBeFalse();
});

it('shows the page only to those who may create a scenario', function () {
    $url = route('workspaces.affairs.votes.scenarios.create', [$this->workspace, $this->affair, $this->vote]);

    $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))->get($url)->assertForbidden();
    linkInventedResult($this->vote);
    $this->actingAs($this->editor)->get($url)->assertForbidden();
});

it('gives guests only the votes of their affair', function () {
    $result = linkInventedResult($this->other);
    $sibling = app(ScenarioRoster::class)->mainScenario(Vote::factory()->for_($this->affair)->create(['council' => Council::NR, 'roster_date' => '2026-12-12']));
    $link = InviteLink::factory()->forAffair($this->affair)->create(['created_by' => $this->editor->id, 'role' => WorkspaceRole::Editor]);
    $browser = str_repeat('b', 48);
    Guest::factory()->through($link)->withSession($browser)->create();
    $this->withCookie(GuestSession::COOKIE, $browser);

    $this->get(route('guest.scenarios.create', [$this->affair, $this->vote]))->assertOk()
        ->assertInertia(fn ($page) => $page->has('sources', 2)->where('sources.1.id', $sibling->id)->where('sources.1.scope', 'affair'));

    $store = fn (array $data) => $this->post(route('guest.scenarios.store', [$this->affair, $this->vote]), ['name' => 'Neu', ...$data]);
    $store(['from_scenario' => $this->source->id])->assertSessionHasErrors('from_scenario');
    $store(['from_result' => $result->id])->assertSessionHasErrors('from_result');
    $store(['from_scenario' => $sibling->id])->assertSessionHasNoErrors();
});

describe('searching for a source', function () {
    beforeEach(function () {
        $this->otherAffair->forceFill(['title' => 'Importverbot für Pelz', 'short_number' => '25.059'])->save();
        $this->result = linkInventedResult($this->other);
        $this->result->officialVote->update(['registration_number' => '31147', 'meaning_yes' => 'Antrag der Mehrheit']);
        $this->find = fn (string $q) => $this->actingAs($this->editor)
            ->getJson(route('workspaces.affairs.votes.scenarios.sources', [$this->workspace, $this->affair, $this->vote, 'q' => $q]))->assertOk();
    });

    it('finds results and scenarios alike', function (string $q, array $types) {
        expect(($this->find)($q)->json('sources.*.type'))->toBe($types);
    })->with([
        'affair' => ['pelz', ['result', 'scenario']],
        'several words, any case' => ['IMPORTVERBOT 25.059', ['result', 'scenario']],
        'number in the Bulletin' => ['25.059/31147', ['result']],
        'title of the result' => ['eintreten', ['result']],
        'kind' => ['resultat pelz', ['result']],
        'scenario' => ['hauptszenario pelz', ['scenario']],
        'wildcards are text' => ['%', []],
        'nothing' => ['gibtesnicht', []],
    ]);

    it('offers a result once, and those without a vote', function () {
        Vote::factory()->for_($this->otherAffair)->create(['council' => Council::NR, 'result_id' => $this->result->id, 'our_position' => OurPosition::No]);
        expect(($this->find)('eintreten')->json('sources.*.id'))->toBe([$this->result->id])
            ->and(($this->find)('eintreten')->json('sources.0.swap'))->toBeTrue();

        Vote::query()->where('result_id', $this->result->id)->update(['result_id' => null]);
        ($this->find)('eintreten')->assertJsonPath('sources.0.id', $this->result->id)
            // No vote, no position: nothing to suggest.
            ->assertJsonPath('sources.0.swap', null)->assertJsonPath('sources.0.meaningYes', 'Antrag der Mehrheit');
        createFrom(['from_result' => $this->result->id])->assertSessionHasNoErrors();
        expect(newStances())->toBe(['lean_yes', 'lean_no', 'abstain', 'unknown', 'unknown']);
    });

    it('does not suggest a direction when the votes disagree', function () {
        Vote::factory()->for_($this->otherAffair)->create(['council' => Council::NR, 'result_id' => $this->result->id, 'our_position' => OurPosition::Yes]);
        ($this->find)('eintreten')->assertJsonPath('sources.0.swap', null);
    });

    it('returns a page at most, and always the scenario one came from', function () {
        Scenario::query()->insert(array_map(fn (int $i) => [
            'id' => (string) Str::uuid(), 'workspace_id' => $this->workspace->id, 'vote_id' => $this->vote->id, 'name' => "Variante {$i}", 'is_main' => false, 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 30)));

        ($this->find)('variante')->assertJsonCount(20, 'sources')->assertJsonPath('more', true);
        ($this->find)('variante 30')->assertJsonCount(1, 'sources')->assertJsonPath('more', false);
        $this->get(route('workspaces.affairs.votes.scenarios.create', [$this->workspace, $this->affair, $this->vote, 'from' => $this->source->id]))
            ->assertInertia(fn ($page) => $page->has('sources', 21)->where('sources.0.id', $this->source->id)->where('more', true));
    });

    it('keeps to the council, the workspace, and for guests the affair', function () {
        $sr = Vote::factory()->for_($this->affair)->create(['council' => Council::SR]);
        app(ScenarioRoster::class)->mainScenario($sr);
        $foreign = Affair::factory()->create(['workspace_id' => Workspace::factory()->create()->id, 'title' => 'Pelz anderswo']);
        app(ScenarioRoster::class)->mainScenario(Vote::factory()->for_($foreign)->create(['council' => Council::NR]));

        expect(($this->find)('')->json('sources.*.affair'))->each->not->toContain('anderswo')
            ->and(($this->find)('')->json('sources'))->toHaveCount(2);

        auth()->logout();
        $link = InviteLink::factory()->forAffair($this->affair)->create(['created_by' => $this->editor->id, 'role' => WorkspaceRole::Editor]);
        Guest::factory()->through($link)->withSession(str_repeat('b', 48))->create();
        $this->withCookie(GuestSession::COOKIE, str_repeat('b', 48))->withCredentials()
            ->getJson(route('guest.scenarios.sources', [$this->affair, $this->vote, 'q' => 'pelz']))->assertOk()->assertJsonCount(0, 'sources');
    });
});
