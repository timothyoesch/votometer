<?php

use App\Enums\OfficialChangeKind;
use App\Enums\WorkspaceRole;
use App\Jobs\Parliament\SyncAffairsJob;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Models\Affair;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\OfficialChange;
use App\Models\Parliament\OfficialResolution;
use App\Models\Parliament\OfficialVote;
use App\Models\Parliament\ParliamentSession;
use App\Models\Result;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Parliament\SessionCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeParliament;

// Shared official data, change log and session days (D-094).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->parliament = FakeParliament::make()->fake();
    $this->workspace = Workspace::factory()->create();
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
});

/**
 * Changes every row of an OData response.
 *
 * @param  array<string, mixed>  $body
 * @return array<string, mixed>
 */
function changeRows(array $body, Closure $change): array
{
    $rows = array_is_list($body['d']) ? $body['d'] : $body['d']['results'];

    return ['d' => ['results' => array_values(array_map($change, $rows))]];
}

function importInto(Workspace $workspace): Affair
{
    test()->actingAs(memberOf($workspace, WorkspaceRole::Editor))
        ->post(route('workspaces.affairs.import', $workspace), ['short_number' => '21.426'])
        ->assertSessionHasNoErrors();

    return Affair::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->sole();
}

function resync(Affair $affair): void
{
    test()->actingAs(memberOf($affair->workspace, WorkspaceRole::Editor))
        ->post(route('workspaces.affairs.resync', [$affair->workspace, $affair]))
        ->assertSessionHasNoErrors();
}

function businessRequests(): int
{
    return count(array_filter(test()->parliament->requested, fn (string $url) => str_contains($url, '/Business?')));
}

/**
 * @return list<string>
 */
function changeKinds(): array
{
    return OfficialChange::query()->orderBy('id')->pluck('kind')->map(fn (OfficialChangeKind $k) => $k->value)->all();
}

describe('reuse', function () {
    it('asks the source once when two workspaces import the same affair', function () {
        importInto($this->workspace);
        importInto(Workspace::factory()->create());

        // DE and FR of one import.
        expect(businessRequests())->toBe(2)->and(OfficialAffair::query()->count())->toBe(1);
    });

    it('asks again once the stored data is older than a day', function () {
        importInto($this->workspace);
        $this->travel(25)->hours();
        importInto(Workspace::factory()->create());

        expect(businessRequests())->toBe(4);
    });

    it('always asks when someone refreshes by hand', function () {
        $affair = importInto($this->workspace);
        resync($affair);

        expect(businessRequests())->toBe(4);
    });
});

describe('change log', function () {
    it('logs nothing at the first import', function () {
        importInto($this->workspace);

        expect(OfficialChange::query()->count())->toBe(0)
            ->and(OfficialResolution::query()->count())->toBe(3);
    });

    it('logs status, title and texts', function () {
        $affair = importInto($this->workspace);
        $this->parliament->transform('Business', fn (array $body) => changeRows($body, fn (array $row) => [
            ...$row,
            'BusinessStatusText' => 'Erledigt',
            'Title' => 'Neuer Titel',
            'SubmittedText' => '<p>Geänderter Text</p>',
        ]));

        resync($affair);

        expect(changeKinds())->toBe(['status', 'title', 'texts']);
        $status = OfficialChange::query()->where('kind', 'status')->sole();
        expect($status->old)->toBe(['status' => 'Beratung in Kommission des Nationalrates abgeschlossen'])
            ->and($status->new)->toBe(['status' => 'Erledigt'])
            ->and($status->summary())->toBe('Status geändert: «Beratung in Kommission des Nationalrates abgeschlossen» → «Erledigt»')
            ->and(OfficialChange::query()->where('kind', 'texts')->sole()->summary())->toBe('Texte geändert: Eingereichter Text');

        // Nothing new the next time.
        resync($affair);
        expect(OfficialChange::query()->count())->toBe(3);
    });

    it('logs new, removed and renamed bills', function () {
        $affair = importInto($this->workspace);
        $this->parliament->transform('Bill', function (array $body) {
            $rows = changeRows($body, fn (array $row) => (int) $row['BillNumber'] === 1 ? [...$row, 'Title' => 'Umbenannt'] : $row)['d']['results'];
            $rows[] = [...$rows[1], 'ID' => 'aaaaaaaa-0000-0000-0000-000000000002', 'BillNumber' => 2, 'Title' => 'Zweite Vorlage'];

            return ['d' => ['results' => $rows]];
        });

        resync($affair);

        $change = OfficialChange::query()->where('kind', 'bills')->sole();
        expect($change->new['added'])->toEqual([['number' => '21.426-2', 'title' => 'Zweite Vorlage']])
            ->and($change->new['renamed'])->toEqual([['number' => '21.426-1', 'title' => 'Umbenannt']])
            ->and($change->new['removed'])->toBe([])
            ->and($change->summary())->toBe('Neue Vorlage: 21.426-2 Zweite Vorlage. Vorlage umbenannt: 21.426-1 Umbenannt.');
    });

    it('logs a new decision but not old ones stored late', function () {
        $affair = importInto($this->workspace);
        $this->travel(3)->days();
        $this->parliament->transform('Resolution', function (array $body) {
            $rows = changeRows($body, fn (array $row) => $row)['d']['results'];
            $rows[] = [...$rows[2], 'ID' => 'bbbbbbbb-0000-0000-0000-000000000001', 'ResolutionDate' => '/Date(1797292800000)/', 'ResolutionText' => 'Abschreibung'];

            return ['d' => ['results' => $rows]];
        });

        // As if decisions had never been stored for it (affairs from before v1.0.0).
        OfficialResolution::query()->whereNot('resolution_date', '>', '2026-01-01')->delete();
        resync($affair);

        $change = OfficialChange::query()->sole();
        expect($change->kind)->toBe(OfficialChangeKind::Resolution)
            ->and($change->occurred_on?->toDateString())->toBe('2026-12-15')
            ->and($change->summary())->toBe('NR (21.426-1): Abschreibung')
            ->and($change->subject)->toBeInstanceOf(OfficialResolution::class);
    });

    it('stores new results globally, logs them, and adds them to no workspace', function () {
        $this->parliament->withFormerMembers();
        SyncParliamentMembersJob::dispatchSync();
        importInto($this->workspace);

        // The fixture vote is older than the import: not news.
        SyncAffairsJob::dispatchSync();
        expect(OfficialVote::query()->count())->toBe(0);

        $this->parliament->transform('Vote', fn (array $body) => changeRows($body, fn (array $row) => [...$row, 'VoteEnd' => '/Date(1797325200000)/']));
        $this->travel(4)->days();
        SyncAffairsJob::dispatchSync();
        SyncAffairsJob::dispatchSync();

        $change = OfficialChange::query()->where('kind', 'result')->sole();
        expect(OfficialVote::query()->count())->toBe(1)
            ->and($change->subject)->toBeInstanceOf(OfficialVote::class)
            ->and($change->summary())->toStartWith('Neues Resultat im NR:')
            ->and(Result::query()->withoutGlobalScope(WorkspaceScope::class)->count())->toBe(0);
    });
});

describe('affair page', function () {
    it('shows no «last updated» time', function () {
        $affair = importInto($this->workspace);

        $this->actingAs($this->editor)->get(route('workspaces.affairs.show', [$this->workspace, $affair]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('affair.official')
                ->missing('affair.official.syncedAt')
                ->where('officialChanges', []));
    });

    it('shows the changes found since the workspace tracks the affair', function () {
        // Another workspace tracked it before: what was found then stays hidden.
        $earlier = importInto(Workspace::factory()->create());
        $this->parliament->transform('Business', fn (array $body) => changeRows($body, fn (array $row) => [...$row, 'BusinessStatusText' => 'Erledigt']));
        resync($earlier);

        $this->travel(1)->hours();
        $affair = importInto($this->workspace);
        $this->parliament->transform('Business', fn (array $body) => changeRows($body, fn (array $row) => [...$row, 'BusinessStatusText' => 'Abgeschrieben']));
        $this->travel(1)->hours();
        resync($affair);

        $this->actingAs($this->editor)->get(route('workspaces.affairs.show', [$this->workspace, $affair]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('officialChanges', 1)
                ->where('officialChanges.0.kind', 'status')
                ->where('officialChanges.0.summary', 'Status geändert: «Erledigt» → «Abgeschrieben»'));
    });
});

describe('session days', function () {
    it('syncs the sessions from OData', function () {
        SyncTopicsJob::dispatchSync();

        expect(ParliamentSession::query()->where('source', 'odata')->orderBy('start_date')->pluck('name')->all())
            ->toBe(['Sommersession 2026', 'Herbstsession 2026', 'Wintersession 2026'])
            ->and(ParliamentSession::query()->where('name', 'Wintersession 2026')->sole()->end_date->toDateString())->toBe('2026-12-18');
    });

    it('knows session days from OData and from the ones entered by hand', function () {
        $calendar = app(SessionCalendar::class);

        expect($calendar->isSessionDay(CarbonImmutable::parse('2026-12-12')))->toBeFalse();
        SyncTopicsJob::dispatchSync();

        expect($calendar->isSessionDay(CarbonImmutable::parse('2026-12-12')))->toBeTrue()
            ->and($calendar->isSessionDay(CarbonImmutable::parse('2026-12-21')))->toBeFalse()
            // Entered by the migration (D-096), not yet in OData.
            ->and($calendar->isSessionDay(CarbonImmutable::parse('2027-03-01')))->toBeTrue()
            ->and($calendar->isSessionDay(CarbonImmutable::parse('2027-03-19')))->toBeTrue()
            ->and($calendar->isSessionDay(CarbonImmutable::parse('2027-03-20')))->toBeFalse();
    });

    it('syncs every two hours from 8 to 20 o\'clock on session days only', function () {
        $event = collect(app(Schedule::class)->events())->firstWhere('description', 'parliament:affairs-session');

        expect($event->expression)->toBe('0 8-20/2 * * *');

        $this->travelTo(CarbonImmutable::parse('2027-03-02 10:00', 'Europe/Zurich'));
        expect($event->filtersPass(app()))->toBeTrue();

        $this->travelTo(CarbonImmutable::parse('2027-03-22 10:00', 'Europe/Zurich'));
        expect($event->filtersPass(app()))->toBeFalse();
    });
});
