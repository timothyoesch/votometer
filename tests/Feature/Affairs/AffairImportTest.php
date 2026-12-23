<?php

use App\Documents\TextDocuments;
use App\Enums\Council;
use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Enums\WorkspaceRole;
use App\Jobs\Parliament\SyncAffairsJob;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Scopes\WorkspaceScope;
use App\Models\SyncRun;
use App\Models\Workspace;
use App\Parliament\Import\OfficialAffairImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->parliament = FakeParliament::make()->fake();
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
});

function importAffair(Workspace $workspace, string $number = '21.426'): TestResponse
{
    return test()->post(route('workspaces.affairs.import', $workspace), ['short_number' => $number]);
}

it('imports 21.426 with its bills and topics (Phase 3 acceptance)', function () {
    $response = $this->actingAs($this->editor)->post(route('workspaces.affairs.import', $this->workspace), ['short_number' => '21.426']);

    $affair = Affair::query()->sole();
    $response->assertRedirect(route('workspaces.affairs.show', [$this->workspace, $affair]));

    expect($affair->short_number)->toBe('21.426')
        ->and($affair->title)->toStartWith('Mehr Ressourcen und Anreize für die 3R-Forschung')
        ->and($affair->businessType?->name_de)->toBe('Parlamentarische Initiative')
        ->and($affair->status)->toBe('Beratung in Kommission des Nationalrates abgeschlossen')
        ->and($affair->submission_date?->toDateString())->toBe('2021-03-18')
        ->and($affair->topics->pluck('name_de')->sort()->values()->all())
        ->toBe(['Finanzwesen', 'Umwelt', 'Wissenschaft und Forschung']);

    $official = $affair->officialAffair;
    expect($official->parl_business_id)->toBe(20210426)
        ->and($official->title_fr)->toStartWith('Méthodes de substitution')
        ->and($official->first_council)->toBe(Council::NR)
        ->and($official->submitted_by)->toBe('Christ Katja')
        ->and($official->bills->pluck('number')->all())->toBe(['21.426-1'])
        ->and($official->bills->first()->title_fr)->not->toBeNull()
        // 21.2004 is listed twice by the API.
        ->and($official->relations->pluck('related_short_number')->sort()->values()->all())->toBe(['21.2004', '24.2014'])
        ->and($official->relations->firstWhere('related_short_number', '21.2004')->related_title)->toStartWith('Jetzt umsteigen!')
        ->and($official->rapporteurs)->toHaveCount(3)
        ->and($official->rapporteurs->every(fn ($r) => $r->official_bill_id === $official->bills->first()->id))->toBeTrue();

    expect(Activity::query()->where('event', 'affair.imported')->exists())->toBeTrue();
});

it('links rapporteurs to synced members', function () {
    SyncParliamentMembersJob::dispatchSync();

    $this->actingAs($this->editor);
    importAffair($this->workspace);

    $names = OfficialAffair::query()->sole()->rapporteurs()->with('person')->get()->pluck('person.last_name')->sort()->values()->all();
    expect($names)->toBe(['Christ', 'Meier', 'de Montmollin']);
});

it('shows the imported affair', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace);
    $affair = Affair::query()->sole();

    $this->get(route('workspaces.affairs.show', [$this->workspace, $affair]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('affairs/Show')
            ->where('affair.shortNumber', '21.426')
            ->has('affair.topics', 3)
            ->has('affair.official.bills', 1)
            ->has('relations', 2)
            ->where('relations.0.affairId', null)
            ->where('can.update', true));
});

it('rejects invalid and unknown numbers', function () {
    $this->actingAs($this->editor);

    importAffair($this->workspace, '21426')->assertSessionHasErrors(['short_number' => __('affairs.import.invalid_number')]);
    importAffair($this->workspace, '99.999')->assertSessionHasErrors(['short_number' => __('affairs.import.not_found', ['number' => '99.999'])]);

    expect(Affair::query()->count())->toBe(0);
});

it('reports when the parliament API is down', function () {
    Sleep::fake();
    $this->parliament->respond('Business', Http::response('down', 503));

    $this->actingAs($this->editor);
    importAffair($this->workspace)->assertSessionHasErrors(['short_number' => __('affairs.import.unavailable')]);
});

it('does not track the same affair twice in a workspace', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace);
    $affair = Affair::query()->sole();

    importAffair($this->workspace)->assertRedirect(route('workspaces.affairs.show', [$this->workspace, $affair]));

    expect(Affair::query()->count())->toBe(1);
});

it('lets two workspaces track the same affair, sharing the official data', function () {
    $other = Workspace::factory()->create();
    $otherEditor = memberOf($other, WorkspaceRole::Editor);

    $this->actingAs($this->editor);
    importAffair($this->workspace);
    $this->actingAs($otherEditor);
    importAffair($other);

    expect(Affair::query()->withoutGlobalScope(WorkspaceScope::class)->count())->toBe(2)
        ->and(OfficialAffair::query()->count())->toBe(1);
});

it('does not let viewers import', function () {
    $this->actingAs(memberOf($this->workspace, WorkspaceRole::Viewer));

    importAffair($this->workspace)->assertForbidden();
});

it('asks the source by Business.ID, which is fast, not by short number (D-113)', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace)->assertRedirect();
    SyncAffairsJob::dispatchSync();

    $businessFilters = collect(Http::recorded())
        ->map(fn (array $pair) => urldecode($pair[0]->url()))
        ->filter(fn (string $url) => str_contains($url, '/Business?'));
    expect($businessFilters)->toHaveCount(4)
        ->and($businessFilters->every(fn (string $url) => str_contains($url, 'ID eq 20210426')))->toBeTrue();
});

it('falls back to the short number when the source has no Business with the derived ID', function () {
    FakeParliament::make()->withoutBusinessById()->fake();
    $this->actingAs($this->editor);

    importAffair($this->workspace)->assertRedirect();

    $urls = collect(Http::recorded())->map(fn (array $pair) => urldecode($pair[0]->url()));
    expect($urls->contains(fn (string $url) => str_contains($url, "BusinessShortNumber eq '21.426'")))->toBeTrue()
        ->and(Affair::query()->sole()->officialAffair->parl_business_id)->toBe(20210426);
});

it('derives the Business.ID from a short number', function (string $number, ?int $id) {
    expect(OfficialAffairImporter::businessId($number))->toBe($id);
})->with([
    ['21.426', 20210426],
    ['24.2014', 20242014],
    ['26.3502', 20263502],
    ['99.123', 19990123],
    ['05.1', 20050001],
    ['21.426.1', null],
    ['abc', null],
]);

it('refreshes all workspaces tracking an affair on re-sync', function () {
    $other = Workspace::factory()->create();
    $otherEditor = memberOf($other, WorkspaceRole::Editor);
    $this->actingAs($otherEditor);
    importAffair($other);
    $this->actingAs($this->editor);
    importAffair($this->workspace);
    $affair = Affair::query()->sole();

    FakeParliament::make()->transform('Business', function (array $body) {
        $body['d']['results'][0]['BusinessStatusText'] = 'Im Nationalrat angenommen';
        $body['d']['results'][0]['Tags'] = '24';
        $body['d']['results'][0]['TagNames'] = 'Finanzwesen';

        return $body;
    })->fake();

    $this->post(route('workspaces.affairs.resync', [$this->workspace, $affair]))->assertRedirect();

    $all = Affair::query()->withoutGlobalScope(WorkspaceScope::class)->get();
    expect($all->pluck('status')->unique()->all())->toBe(['Im Nationalrat angenommen'])
        ->and($affair->refresh()->topics->pluck('name_de')->all())->toBe(['Finanzwesen']);
});

it('keeps workspace fields on re-sync', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace);
    $affair = Affair::query()->sole();
    $briefing = app(TextDocuments::class)->create($affair, 'Briefing', null, $this->editor);
    app(TextDocuments::class)->pin($briefing, $this->editor);

    $this->post(route('workspaces.affairs.resync', [$this->workspace, $affair]));

    expect($briefing->refresh()->is_briefing)->toBeTrue();
});

it('refreshes tracked affairs every night', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace);

    FakeParliament::make()->transform('Business', function (array $body) {
        $body['d']['results'][0]['BusinessStatusText'] = 'Erledigt';

        return $body;
    })->fake();

    SyncAffairsJob::dispatchSync();

    $run = SyncRun::latestOf(SyncType::Affairs);
    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->stats['refreshed'])->toBe(1)
        ->and(Affair::query()->sole()->status)->toBe('Erledigt');
});

it('ignores deleted affairs in the nightly refresh', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace);
    Affair::query()->sole()->delete();

    SyncAffairsJob::dispatchSync();

    expect(SyncRun::latestOf(SyncType::Affairs)->stats['affairs'])->toBe(0);
});

it('stores the sanitised texts of the affair and shows them (D-061)', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace);

    $official = OfficialAffair::query()->sole();
    expect($official->submitted_text)->toStartWith('<p>Die gesetzlichen Grundlagen werden so angepasst')
        ->and($official->reason_text)->toStartWith('<p>Der Bundesrat hat die Zeichen bereits erkannt')
        ->and($official->initial_situation)->toStartWith('<h2><strong>Medienmitteilung')
        ->and($official->initial_situation)->not->toContain('class=')
        ->and($official->federal_council_response_text)->toBeNull();

    $this->get(route('workspaces.affairs.show', [$this->workspace, Affair::query()->sole()]))
        ->assertInertia(fn ($page) => $page
            ->where('affair.official.texts.submitted', $official->submitted_text)
            ->where('affair.official.texts.councilResponse', null)
            ->etc());
});

it('backfills the texts of already imported affairs from the raw record', function () {
    $this->actingAs($this->editor);
    importAffair($this->workspace);
    OfficialAffair::query()->update(['submitted_text' => null, 'reason_text' => null]);

    $migration = require database_path('migrations/2026_12_15_000001_add_texts_to_official_affairs.php');
    $migration->down();
    $migration->up();

    expect(OfficialAffair::query()->sole()->submitted_text)->toStartWith('<p>Die gesetzlichen Grundlagen');
});
