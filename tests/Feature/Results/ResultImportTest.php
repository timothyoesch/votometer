<?php

use App\Enums\WorkspaceRole;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Affair;
use App\Models\Parliament\OfficialVote;
use App\Models\Result;
use App\Models\Workspace;
use App\Tally\OfficialResultService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeParliament;

// «Resultat importieren» without the affair, and the «Resultate» list (D-095).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->parliament = FakeParliament::make()->withFormerMembers()->fake();
    SyncParliamentMembersJob::dispatchSync();
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
});

function lookUpResult(string $reference, ?string $shortNumber = null): TestResponse
{
    return test()->actingAs(test()->editor)->postJson(
        route('workspaces.results.lookup', test()->workspace),
        ['reference' => $reference, 'short_number' => $shortNumber],
    );
}

function importResult(array $data = []): TestResponse
{
    return test()->actingAs(test()->editor)->post(route('workspaces.results.store', test()->workspace), [
        'short_number' => '21.426', 'council' => 'NR', 'source_id' => '33896', 'title' => 'Fristverlängerung', 'majority_rule' => 'simple',
        ...$data,
    ]);
}

describe('lookup', function () {
    it('finds the vote and says the affair comes along', function () {
        lookUpResult('namentlich - nominatif: 21.426/30156')
            ->assertOk()
            ->assertJsonCount(1, 'candidates')
            ->assertJsonPath('candidates.0.sourceId', '33896')
            ->assertJsonPath('candidates.0.affair.shortNumber', '21.426')
            ->assertJsonPath('candidates.0.affair.id', null)
            ->assertJsonPath('candidates.0.affair.manual', false)
            ->assertJsonPath('candidates.0.resultId', null);

        // Nothing in the workspace yet; the official data is shared.
        expect(Affair::query()->count())->toBe(0);
    });

    it('finds a National Council vote from a record link without the affair number', function () {
        lookUpResult('https://www.parlament.ch/poly/Abstimmung/52/out/vote_52_30156.pdf')
            ->assertOk()
            ->assertJsonPath('candidates.0.affair.shortNumber', '21.426')
            ->assertJsonPath('candidates.0.reference', '21.426/30156');
    });

    it('offers every vote with the number when there are several', function () {
        $this->parliament->transform('Vote', function (array $body) {
            $rows = $body['d']['results'];
            $rows[] = [...$rows[0], 'ID' => 12345, 'BusinessShortNumber' => '19.400', 'BusinessTitle' => 'Älteres Geschäft', 'VoteEnd' => '/Date(1560000000000)/'];

            return ['d' => ['results' => $rows]];
        });

        lookUpResult('30156')
            ->assertOk()
            ->assertJsonCount(2, 'candidates')
            // The newest first.
            ->assertJsonPath('candidates.0.affair.shortNumber', '21.426')
            ->assertJsonPath('candidates.1.affair.shortNumber', '19.400');
    });

    it('asks for the affair number for a Council of States link, then finds the vote', function () {
        lookUpResult('https://www.parlament.ch/poly/AbstimmungSR/52/out/Abstimmung_52_8620.pdf')
            ->assertStatus(422)
            ->assertJsonPath('reason', 'affair_needed');

        lookUpResult('https://www.parlament.ch/poly/AbstimmungSR/52/out/Abstimmung_52_8620.pdf', '21.426')
            ->assertStatus(422)
            ->assertJsonPath('reason', 'not_found');
    });

    it('asks for the affair number when the number alone finds nothing', function () {
        lookUpResult('99999')->assertStatus(422)->assertJsonPath('reason', 'affair_needed');
    });

    it('says when the affair number is unknown', function () {
        lookUpResult('99.999/30156')->assertStatus(422)->assertJsonPath('reason', 'unknown_number');
    });

    it('points to the result when the workspace has it already', function () {
        importResult()->assertSessionHasNoErrors();
        $affair = Affair::query()->sole();

        lookUpResult('21.426/30156')
            ->assertJsonPath('candidates.0.affair.id', $affair->id)
            ->assertJsonPath('candidates.0.resultId', Result::query()->sole()->id);
    });
});

describe('import', function () {
    it('imports the affair and the result in one step', function () {
        $response = importResult();

        $affair = Affair::query()->sole();
        $result = Result::query()->sole();
        $response->assertRedirect(route('workspaces.affairs.results.show', [$this->workspace, $affair, $result]));

        expect($affair->short_number)->toBe('21.426')
            ->and($affair->isImported())->toBeTrue()
            ->and($result->affair_id)->toBe($affair->id)
            ->and($result->title)->toBe('Fristverlängerung')
            ->and($result->officialVote->votings()->count())->toBe(200)
            ->and(Activity::query()->whereIn('event', ['affair.imported', 'result.added'])->pluck('event')->sort()->values()->all())
            ->toBe(['affair.imported', 'result.added'])
            ->and(data_get(session()->all(), 'inertia.flash_data.toast.message'))->toBe('Das Geschäft 21.426 und das Resultat wurden importiert.');
    });

    it('adds the result to the affair the workspace tracks', function () {
        $this->actingAs($this->editor)->post(route('workspaces.affairs.import', $this->workspace), ['short_number' => '21.426']);

        importResult()->assertSessionHasNoErrors();

        expect(Affair::query()->count())->toBe(1)
            ->and(Result::query()->sole()->affair_id)->toBe(Affair::query()->sole()->id)
            ->and(data_get(session()->all(), 'inertia.flash_data.toast.message'))->toBe('Das Resultat wurde importiert.');
    });

    it('keeps the existing result when it is imported again', function () {
        importResult();
        importResult(['title' => 'Anderer Titel'])->assertSessionHasNoErrors();

        expect(Result::query()->sole()->title)->toBe('Fristverlängerung')
            ->and(data_get(session()->all(), 'inertia.flash_data.toast.type'))->toBe('info');
    });

    it('refuses an affair entered by hand', function () {
        Affair::factory()->create(['workspace_id' => $this->workspace->id, 'short_number' => '21.426', 'official_affair_id' => null]);

        importResult()->assertSessionHasErrors('source_id');

        expect(Result::query()->count())->toBe(0)->and(Affair::query()->count())->toBe(1);
    });

    it('saves neither the affair nor the result when adding the result fails', function () {
        $this->mock(OfficialResultService::class)->shouldReceive('attach')->andThrow(new RuntimeException('Abbruch'));

        importResult()->assertSessionHasErrors('source_id');

        expect(Affair::query()->count())->toBe(0)
            ->and(Result::query()->count())->toBe(0)
            ->and(Activity::query()->where('event', 'affair.imported')->exists())->toBeFalse()
            // The official data stays: it is shared and public.
            ->and(OfficialVote::query()->count())->toBe(1);
    });

    it('refuses a vote of another affair or council', function () {
        importResult(['council' => 'SR'])->assertSessionHasErrors('source_id');
        importResult(['source_id' => '99999'])->assertSessionHasErrors('source_id');

        expect(Affair::query()->count())->toBe(0);
    });

    it('is only for editors', function () {
        $viewer = memberOf($this->workspace, WorkspaceRole::Viewer);

        $this->actingAs($viewer)->get(route('workspaces.results.create', $this->workspace))->assertForbidden();
        $this->actingAs($viewer)->postJson(route('workspaces.results.lookup', $this->workspace), ['reference' => '21.426/30156'])->assertForbidden();
        $this->actingAs($viewer)->post(route('workspaces.results.store', $this->workspace), [])->assertForbidden();
    });
});

describe('list', function () {
    it('lists the workspace\'s results with their outcome', function () {
        importResult();
        $other = Workspace::factory()->create();

        $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer))
            ->get(route('workspaces.results.index', $this->workspace))
            ->assertInertia(fn (Assert $page) => $page
                ->component('results/Index')
                ->has('results.data', 1)
                ->where('results.data.0.title', 'Fristverlängerung')
                ->where('results.data.0.council', 'NR')
                ->where('results.data.0.affair.shortNumber', '21.426')
                ->where('results.data.0.outcome', fn (string $outcome) => in_array($outcome, ['accepted', 'rejected', 'tie'], true))
                ->where('can.import', false));

        $this->actingAs(memberOf($other, WorkspaceRole::Owner))
            ->get(route('workspaces.results.index', $other))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0));
    });

    it('filters by council and search', function () {
        importResult();

        $this->actingAs($this->editor)->get(route('workspaces.results.index', [$this->workspace, 'council' => 'SR']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0));
        $this->actingAs($this->editor)->get(route('workspaces.results.index', [$this->workspace, 'q' => '21.426']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 1));
        $this->actingAs($this->editor)->get(route('workspaces.results.index', [$this->workspace, 'q' => 'nichts']))
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0));
    });
});
