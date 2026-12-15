<?php

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\WorkspaceRole;
use App\Guests\GuestSession;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Affair;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialVote;
use App\Models\Result;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\OfficialResultService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->parliament = FakeParliament::make()->withFormerMembers()->fake();
    SyncParliamentMembersJob::dispatchSync();

    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->nr = trackedAffair(20210426, '21.426');
    $this->sr = trackedAffair(20260042, '26.042');
    $this->parliament->requested = [];
});

function trackedAffair(int $businessId, string $shortNumber): Affair
{
    $official = OfficialAffair::query()->create(['parl_business_id' => $businessId, 'short_number' => $shortNumber, 'title_de' => "Geschäft {$shortNumber}"]);

    return Affair::factory()->create(['workspace_id' => test()->workspace->id, 'official_affair_id' => $official->id, 'short_number' => $shortNumber]);
}

function lookUp(Affair $affair, array $query, ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? test()->editor)->getJson(route('workspaces.affairs.results.candidates', [test()->workspace, $affair, ...$query]));
}

/** Like pasting into the field. */
function paste(Affair $affair, ?string $text, ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? test()->editor)->postJson(route('workspaces.affairs.results.lookup', [test()->workspace, $affair]), ['reference' => $text]);
}

function addResult(Affair $affair, array $data = [], ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? test()->editor)->post(route('workspaces.affairs.results.store', [test()->workspace, $affair]), [
        'council' => 'SR', 'source_id' => 'Council_2_8755', 'title' => 'Gesamtabstimmung SR', 'majority_rule' => 'simple', ...$data,
    ]);
}

describe('looking up by what the Bulletin shows', function () {
    it('finds National Council votes', function (string $pasted) {
        paste($this->nr, $pasted)->assertOk()
            ->assertJsonCount(1, 'candidates')
            ->assertJsonPath('candidates.0.sourceId', '33896')
            ->assertJsonPath('candidates.0.council', 'NR')
            ->assertJsonPath('candidates.0.reference', '21.426/30156')
            // No subject: named after what Ja means.
            ->assertJsonPath('candidates.0.title', 'Antrag der Kommission (Fristverlängerung)')
            ->assertJsonPath('candidates.0.resultId', null);
    })->with([
        'namentlich - nominatif: 21.426/30156',
        '30156',
        'https://www.parlament.ch/poly/Abstimmung/52/out/vote_52_30156.pdf',
    ]);

    it('finds Council of States votes', function (string $pasted) {
        paste($this->sr, $pasted)->assertOk()
            ->assertJsonCount(1, 'candidates')
            ->assertJsonPath('candidates.0.sourceId', 'Council_2_8755')
            ->assertJsonPath('candidates.0.council', 'SR')
            ->assertJsonPath('candidates.0.reference', '26.042/8755')
            ->assertJsonPath('candidates.0.title', 'Gesamtabstimmung');
    })->with([
        'namentlich - nominatif: 26.042/8755',
        '8755',
        'https://www.parlament.ch/poly/AbstimmungSR/52/out/Abstimmung_52_8755.pdf',
    ]);

    it('does not take the ID of the source for the number', function () {
        paste($this->nr, '21.426/33896')->assertStatus(422)->assertJsonPath('reason', 'not_found');
    });

    it('offers both when each council has a vote with this number', function () {
        $this->parliament->transform('Vote', fn () => ['d' => ['results' => [['ID' => 1, 'RegistrationNumber' => 8755, 'Subject' => 'Alt', 'VoteEnd' => '/Date(1734681934159)/']]]]);

        expect(paste($this->sr, '26.042/8755')->assertOk()->json('candidates.*.council'))->toBe(['NR', 'SR'])
            // The address says which one.
            ->and(paste($this->sr, 'https://www.parlament.ch/poly/AbstimmungSR/52/out/Abstimmung_52_8755.pdf')->json('candidates.*.council'))->toBe(['SR']);
    });

    it('explains mistakes', function (?string $pasted, string $reason, string $message) {
        paste($this->nr, $pasted)->assertStatus(422)->assertJsonPath('reason', $reason)->assertJsonPath('message', $message);
    })->with([
        'nothing' => [null, 'empty', 'Fügen Sie den Verweis aus dem Amtlichen Bulletin ein, zum Beispiel «25.059/31147».'],
        'only the affair' => ['21.426', 'number_missing', '«21.426» ist nur die Nummer des Geschäfts. Es fehlt die Nummer der Abstimmung nach dem Schrägstrich, zum Beispiel «21.426/31147».'],
        'unknown number' => ['21.426/99', 'not_found', 'Im Geschäft 21.426 gibt es keine Abstimmung mit der Nummer 99. Prüfen Sie die Nummer. Resultate des Ständerates erscheinen meist erst am Morgen nach der Abstimmung.'],
        'another affair' => ['26.042/8755', 'other_affair', '«26.042/8755» gehört zum Geschäft 26.042, nicht zu 21.426. Fügen Sie das Resultat dort hinzu.'],
        'an affair nobody tracks' => ['25.059/31147', 'unknown_affair', '«25.059/31147» gehört zum Geschäft 25.059, nicht zu 21.426. Erfassen Sie zuerst das Geschäft 25.059 und fügen Sie das Resultat dort hinzu.'],
    ]);

    it('asks no source before the text makes sense, and never opens a pasted address', function () {
        foreach (['', 'x', '21.426', '26.042/8755', 'https://example.com/21.426/30156'] as $pasted) {
            paste($this->nr, $pasted)->assertStatus(422);
        }
        expect($this->parliament->requested)->toBe([]);

        paste($this->nr, 'https://www.parlament.ch/poly/Abstimmung/52/out/vote_52_30156.pdf')->assertOk();
        expect($this->parliament->requested)->toHaveCount(1)->and($this->parliament->requested[0])->toContain('/odata.svc/Vote?');
    });

    it('leads to the other affair, but only in this workspace', function () {
        paste($this->nr, '26.042/8755')->assertJsonPath('affair.id', $this->sr->id);

        $foreign = Affair::factory()->create(['workspace_id' => Workspace::factory()->create()->id, 'short_number' => '25.059']);
        expect(paste($this->nr, '25.059/31147')->assertJsonPath('affair', null)->getContent())->not->toContain($foreign->id);
    });

    it('finds a vote that is newer than the stored list', function () {
        $this->parliament->transform('Vote', fn (array $body) => ['d' => ['results' => [['ID' => 1, 'RegistrationNumber' => 1]]]]);
        lookUp($this->nr, ['council' => 'NR'])->assertJsonCount(1, 'candidates');

        $this->parliament->transform('Vote', fn (array $body) => $body);
        paste($this->nr, '30156')->assertOk()->assertJsonPath('candidates.0.sourceId', '33896');
    });

    it('does not call a number wrong while a source is down', function () {
        $this->parliament->respond('OpenParlData', Http::response('', 400));

        // Found in the other council: good enough.
        paste($this->nr, '30156')->assertOk()->assertJsonCount(1, 'candidates');
        paste($this->nr, '99')->assertStatus(503)->assertJsonPath('reason', 'unavailable')->assertJsonPath('message', __('results.errors.unavailable'));
    });
});

describe('listing', function () {
    it('lists the votes of one council, the newest first, and marks those already added', function () {
        addResult($this->sr)->assertSessionHasNoErrors();

        $candidates = lookUp($this->sr, ['council' => 'SR'])->assertOk()->assertJsonCount(6, 'candidates')->json('candidates');
        $times = array_column($candidates, 'votedAt');
        $sorted = $times;
        rsort($sorted);

        expect($times)->toBe($sorted)
            ->and(collect($candidates)->whereNotNull('resultId')->pluck('resultId', 'sourceId')->all())->toBe(['Council_2_8755' => Result::query()->sole()->id]);
        lookUp($this->sr, [])->assertJsonValidationErrors('council');
    });

    it('is for editors, and for affairs from Curia Vista', function () {
        $viewer = memberOf($this->workspace, WorkspaceRole::Viewer);
        lookUp($this->nr, ['council' => 'NR'], $viewer)->assertForbidden();
        paste($this->nr, '30156', $viewer)->assertForbidden();
        addResult($this->sr, as: $viewer)->assertForbidden();

        $manual = Affair::factory()->create(['workspace_id' => $this->workspace->id]);
        lookUp($manual, ['council' => 'NR'])->assertForbidden();
        addResult($manual)->assertForbidden();
    });
});

describe('pages', function () {
    it('opens the page to add one without asking any source', function () {
        $url = fn (array $query = []) => route('workspaces.affairs.results.create', [$this->workspace, $this->sr, ...$query]);
        $vote = Vote::factory()->for_($this->sr)->create(['council' => Council::SR]);
        $elsewhere = Vote::factory()->for_($this->nr)->create();

        $this->actingAs($this->editor)->get($url(['vote' => $vote->id, 'reference' => '26.042/8755']))->assertOk()
            ->assertInertia(fn ($page) => $page->component('results/Create')->where('vote.id', $vote->id)->where('reference', '26.042/8755'));
        $this->get($url(['vote' => $elsewhere->id]))->assertInertia(fn ($page) => $page->where('vote', null)->where('reference', null));
        expect($this->parliament->requested)->toBe([]);

        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))->get($url())->assertForbidden();
    });

    it('shows a result without a vote, also to viewers and guests of the affair', function () {
        addResult($this->sr);
        $result = Result::query()->sole();
        $check = fn (bool $edit) => fn ($page) => $page->component('results/Show')
            ->where('result.yes', 41)->where('result.no', 0)->where('result.outcome', 'accepted')->where('result.reference', '26.042/8755')
            ->has('result.rows', 46)->has('votes', 0)->where('can.update', $edit);

        $url = route('workspaces.affairs.results.show', [$this->workspace, $this->sr, $result]);
        $this->get($url)->assertOk()->assertInertia($check(true));
        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))->get($url)->assertOk()->assertInertia($check(false));
        auth()->logout();

        $link = InviteLink::factory()->forAffair($this->sr)->create(['created_by' => $this->editor->id]);
        Guest::factory()->through($link)->withSession(str_repeat('b', 48))->create();
        $this->withCookie(GuestSession::COOKIE, str_repeat('b', 48));
        $this->get(route('guest.results.show', [$this->sr, $result]))->assertOk()->assertInertia($check(false));
        $this->get(route('guest.results.show', [$this->nr, $result]))->assertNotFound();
        $this->get(route('guest.affair', $this->sr))->assertInertia(fn ($page) => $page->has('affair.results', 1)->where('can.addResults', false));
    });

    it('lists the results of the affair, and offers those of the council on the vote page', function () {
        addResult($this->sr);
        $sr = Vote::factory()->for_($this->sr)->create(['council' => Council::SR, 'roster_date' => '2026-12-08']);
        $nr = Vote::factory()->for_($this->sr)->create(['council' => Council::NR]);
        $show = fn (Vote $vote) => route('workspaces.affairs.votes.show', [$this->workspace, $this->sr, $vote]);

        $this->get(route('workspaces.affairs.show', [$this->workspace, $this->sr]))
            ->assertInertia(fn ($page) => $page->where('affair.results.0.title', 'Gesamtabstimmung SR')->where('can.addResults', true));
        $this->get($show($sr))->assertInertia(fn ($page) => $page->has('results', 1)->where('result', null));
        $this->get($show($nr))->assertInertia(fn ($page) => $page->has('results', 0));
    });

    it('goes on with the result after importing its affair', function () {
        $workspace = Workspace::factory()->create();
        $this->actingAs(memberOf($workspace, WorkspaceRole::Editor))
            ->post(route('workspaces.affairs.import', $workspace), ['short_number' => '21.426', 'reference' => '21.426/30156']);

        $affair = Affair::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->sole();
        expect($affair->official_affair_id)->not->toBeNull();
        $this->post(route('workspaces.affairs.import', $workspace), ['short_number' => '21.426', 'reference' => '21.426/30156'])
            ->assertRedirect(route('workspaces.affairs.results.create', [$workspace, $affair, 'reference' => '21.426/30156']));
    });
});

it('does not let people wait as long as the nightly sync', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));

    paste($this->sr, '8755')->assertStatus(503)->assertJsonPath('reason', 'unavailable');
    // One attempt each: the affair in OData and in OpenParlData.
    expect(config('votometer.parliament.timeout'))->toBeLessThanOrEqual(25)
        ->and(config('votometer.parliament.retries'))->toBe(1);
});

it('suggests the majority of all members where the subject says so', function (?string $subject, ?string $yes, string $rule) {
    $this->parliament->transform('Vote', fn () => ['d' => ['results' => [['ID' => 1, 'RegistrationNumber' => 1, 'Subject' => $subject, 'MeaningYes' => $yes]]]]);

    lookUp($this->nr, ['council' => 'NR'])->assertJsonPath('candidates.0.majorityRule', $rule);
})->with([
    'German' => ["Anhang 6\r\nArt. 47 Abs. 1bis - Ausgabenbremse", null, 'absolute_members'],
    'French' => ['Art. 1 - vote sur le frein aux dépenses', null, 'absolute_members'],
    'only in what Ja means' => ['Art. 1 Abs. 1', 'Zustimmung nach der Regel über die Ausgabenbremse', 'absolute_members'],
    'urgency' => ['Abstimmung über die Dringlichkeitsklausel', null, 'absolute_members'],
    'anything else' => ['Gesamtabstimmung', 'Annahme des Entwurfes', 'simple'],
]);

describe('adding', function () {
    it('adds a result without any vote', function () {
        addResult($this->sr, ['majority_rule' => 'absolute_members'])->assertSessionHasNoErrors()
            ->assertRedirect(route('workspaces.affairs.results.show', [$this->workspace, $this->sr, Result::query()->sole()]));

        $result = Result::query()->sole();
        expect($result->only(['title', 'majority_rule', 'created_by', 'workspace_id']))->toBe([
            'title' => 'Gesamtabstimmung SR', 'majority_rule' => MajorityRule::AbsoluteMembers, 'created_by' => $this->editor->id, 'workspace_id' => $this->workspace->id,
        ])
            ->and($result->officialVote->yes_count)->toBe(41)
            ->and(Vote::query()->count())->toBe(0)
            ->and(Activity::query()->where('event', 'result.added')->where('subject_id', $result->id)->exists())->toBeTrue();
    });

    it('keeps one per affair, and what was entered for it', function () {
        addResult($this->sr);
        addResult($this->sr, ['title' => 'Nochmals'])->assertSessionHasNoErrors();
        expect(Result::query()->sole()->title)->toBe('Gesamtabstimmung SR');

        // Deleted ones can be added again.
        $this->delete(route('workspaces.affairs.results.destroy', [$this->workspace, $this->sr, Result::query()->sole()]));
        addResult($this->sr, ['title' => 'Nochmals']);
        expect(Result::query()->sole()->title)->toBe('Nochmals')->and(OfficialVote::query()->count())->toBe(1);
    });

    it('links it to a vote in one step', function () {
        $vote = Vote::factory()->for_($this->sr)->create(['council' => Council::SR, 'roster_date' => '2026-12-08']);

        addResult($this->sr, ['vote_id' => $vote->id])->assertSessionHasNoErrors()
            ->assertRedirect(route('workspaces.affairs.votes.show', [$this->workspace, $this->sr, $vote]));
        expect($vote->refresh()->result_id)->toBe(Result::query()->sole()->id);
    });

    it('adds nothing if it cannot be linked', function () {
        $nr = Vote::factory()->for_($this->sr)->create(['council' => Council::NR]);
        $elsewhere = Vote::factory()->for_($this->nr)->create(['council' => Council::SR]);

        addResult($this->sr, ['vote_id' => $nr->id])->assertSessionHasErrors('vote_id');
        addResult($this->sr, ['vote_id' => $elsewhere->id])->assertSessionHasErrors('vote_id');
        expect(Result::query()->count())->toBe(0);
    });

    it('says when the source is down or the vote is not of this affair', function () {
        addResult($this->sr, ['source_id' => '33896'])->assertSessionHasErrors(['source_id' => __('results.errors.not_found')]);
        $this->travel(10)->minutes();
        $this->parliament->respond('OpenParlData', Http::response('', 400));
        addResult($this->sr)->assertSessionHasErrors(['source_id' => __('results.errors.unavailable')]);
        expect(Result::query()->count())->toBe(0);
    });
});

describe('editing and linking', function () {
    beforeEach(function () {
        addResult($this->sr);
        $this->result = Result::query()->sole();
        $this->url = fn (string $name) => route("workspaces.affairs.results.{$name}", [$this->workspace, $this->sr, $this->result]);
        $this->vote = Vote::factory()->for_($this->sr)->create(['council' => Council::SR, 'roster_date' => '2026-12-08']);
        $this->link = fn (Vote $vote, string $result) => $this->put(route('workspaces.affairs.votes.result.update', [$this->workspace, $vote->affair_id, $vote]), ['result_id' => $result]);
    });

    it('changes title and majority rule', function () {
        $this->patch(($this->url)('update'), ['title' => ' Neu ', 'majority_rule' => 'absolute_members'])->assertSessionHasNoErrors();
        expect($this->result->refresh()->title)->toBe('Neu')->and($this->result->majority_rule)->toBe(MajorityRule::AbsoluteMembers);

        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer));
        $this->patch(($this->url)('update'), ['title' => 'X', 'majority_rule' => 'simple'])->assertForbidden();
        $this->delete(($this->url)('destroy'))->assertForbidden();
    });

    it('links an added result without asking the source', function () {
        $this->parliament->requested = [];
        ($this->link)($this->vote, $this->result->id)->assertSessionHasNoErrors();

        expect($this->vote->refresh()->result_id)->toBe($this->result->id)
            ->and($this->vote->mainScenario->isFrozen())->toBeTrue()
            ->and($this->parliament->requested)->toBe([]);
    });

    it('refuses results of another council, affair or workspace', function () {
        $nr = Vote::factory()->for_($this->sr)->create(['council' => Council::NR]);
        $elsewhere = Vote::factory()->for_($this->nr)->create(['council' => Council::SR]);

        ($this->link)($nr, $this->result->id)->assertSessionHasErrors('result_id');
        ($this->link)($elsewhere, $this->result->id)->assertSessionHasErrors('result_id');
        expect(fn () => app(OfficialResultService::class)->link($elsewhere, $this->result, $this->editor))->toThrow(ValidationException::class)
            ->and(Vote::query()->whereNotNull('result_id')->count())->toBe(0);
    });

    it('cannot be deleted while a vote is compared with it', function () {
        ($this->link)($this->vote, $this->result->id);
        $this->delete(($this->url)('destroy'))->assertSessionHasErrors(['result' => __('results.in_use')]);
        expect($this->vote->refresh()->hasResult())->toBeTrue();

        $this->delete(route('workspaces.affairs.votes.result.destroy', [$this->workspace, $this->sr, $this->vote]));
        $this->delete(($this->url)('destroy'))->assertSessionHasNoErrors();
        expect(Result::query()->count())->toBe(0);
    });

    it('outlives a deleted vote', function () {
        ($this->link)($this->vote, $this->result->id);
        $this->delete(route('workspaces.affairs.votes.destroy', [$this->workspace, $this->sr, $this->vote]));

        expect(Result::query()->sole()->id)->toBe($this->result->id);
        $this->delete(($this->url)('destroy'))->assertSessionHasNoErrors();
    });
});
