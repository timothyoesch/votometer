<?php

use App\Enums\Council;
use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\Person;
use App\Models\SyncRun;
use App\Parliament\Roster;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 03:00'));
    $this->parliament = FakeParliament::make();
});

function syncMembers(FakeParliament $parliament): SyncRun
{
    $parliament->fake();
    SyncParliamentMembersJob::dispatchSync();

    return SyncRun::latestOf(SyncType::Members);
}

it('builds the rosters of both councils', function () {
    $run = syncMembers($this->parliament);

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->stats['health']['errors'])->toBe([])
        ->and($run->stats['health']['warnings'])->toBe([]);

    $roster = app(Roster::class);
    $nr = $roster->members(Council::NR, today());
    $sr = $roster->members(Council::SR, today());

    expect($nr)->toHaveCount(200)->and($sr)->toHaveCount(45);

    // Every member has canton, parl group, party and seat (PLAN.md §10, Phase 2).
    foreach ($nr->concat($sr) as $membership) {
        expect($membership->canton)->not->toBeNull()
            ->and($membership->person->parlGroupMemberships)->toHaveCount(1)
            ->and($membership->person->partyMemberships)->toHaveCount(1)
            ->and($membership->seat_number)->not->toBeNull();
    }

    expect($nr->pluck('seat_number')->unique())->toHaveCount(200)
        ->and($sr->pluck('seat_number')->unique())->toHaveCount(45);
});

it('reports the vacant Ticino seat of Marco Chiesa', function () {
    $run = syncMembers($this->parliament);
    $sr = $run->stats['health']['councils']['SR'];

    expect($sr['active'])->toBe(45)
        ->and($sr['open_seats'])->toBe(1)
        ->and($sr['vacancies'])->toHaveCount(1)
        // jsonb sorts keys, so compare without key order.
        ->and($sr['vacancies'][0])->toEqualCanonicalizing([
            'canton' => 'TI',
            'person' => 'Marco Chiesa',
            'person_number' => 4159,
            'left_on' => '2026-12-09',
        ])
        ->and($run->stats['health']['councils']['NR']['vacancies'])->toBe([]);
});

it('builds the roster for any day, e.g. the SR vote of 08.12.2026 with 46 members', function () {
    syncMembers($this->parliament);
    $roster = app(Roster::class);

    $sr = $roster->members(Council::SR, '2026-12-08');

    expect($sr)->toHaveCount(46)
        ->and($sr->pluck('person.person_number'))->toContain(4159);

    // Announced changes: three NR successors start on 01.03.2027.
    expect($roster->count(Council::NR, '2027-03-01'))->toBe(198);
});

it('treats both mandate dates as inclusive', function () {
    syncMembers($this->parliament);
    $chiesa = Person::query()->where('person_number', 4159)->sole();

    $mandate = $chiesa->councilMemberships()->where('council', Council::SR)->firstOrFail();

    expect($mandate->end_date->toDateString())->toBe('2026-12-09')
        ->and($mandate->isActiveOn('2026-12-09'))->toBeTrue()
        ->and($mandate->isActiveOn('2026-12-10'))->toBeFalse();
});

it('stores each mandate once, although the API repeats it per parl-group period', function () {
    $run = syncMembers($this->parliament);
    $rows = FakeParliament::rows('roster-member-council-history-de.json');
    $unique = count(array_unique(array_column($rows, 'ID')));

    expect(count($rows))->toBeGreaterThan($unique)
        ->and(CouncilMembership::query()->count())->toBe($unique)
        ->and($run->stats['council_memberships']['unique'])->toBe($unique);
});

it('keeps all mandates of a person (Werner Salzmann: NR, then SR)', function () {
    syncMembers($this->parliament);
    $salzmann = Person::query()->where('person_number', 4172)->sole();

    expect($salzmann->councilMemberships->pluck('council')->map->value->all())->toContain('NR', 'SR')
        ->and($salzmann->currentCouncilMembership?->council)->toBe(Council::SR)
        ->and($salzmann->person_id_code)->not->toBeNull();
});

it('finds the council presidents', function () {
    syncMembers($this->parliament);
    $roster = app(Roster::class);

    expect($roster->president(Council::NR, today())?->person->last_name)->toBe('Christ')
        ->and($roster->president(Council::SR, today())?->person->last_name)->toBe('Salzmann')
        ->and($roster->president(Council::NR, '2026-06-01')?->person->last_name)->toBe('Page');
});

it('stores reference data in German and French', function () {
    syncMembers($this->parliament);

    $ticino = Canton::query()->where('abbreviation', 'TI')->sole();
    $sp = ParlGroup::query()->where('code', 'S')->sole();

    expect(Canton::query()->count())->toBe(26)
        ->and($ticino->name_de)->toBe('Tessin')
        ->and($ticino->name_fr)->toBe('Tessin')
        ->and($sp->name_fr)->not->toBeNull()
        ->and($sp->name_fr)->not->toBe($sp->name_de);
});

it('normalises parl group colours and fills missing ones from votings (D-020)', function () {
    syncMembers($this->parliament);

    expect(ParlGroup::query()->where('code', 'RL')->value('color_hex'))->toBe('#0094EB')
        ->and(ParlGroup::query()->where('code', 'GL')->value('color_hex'))->toBe('#EE82EE')
        ->and(ParlGroup::query()->where('code', 'FRAKTIONSLOS')->value('color_hex'))->toBe('#D2D22D');
});

it('keeps an admin colour override', function () {
    syncMembers($this->parliament);
    ParlGroup::query()->where('code', 'GL')->update(['color_override' => '#A6CF42']);

    syncMembers(FakeParliament::make());

    $gl = ParlGroup::query()->where('code', 'GL')->sole();
    expect($gl->color)->toBe('#A6CF42')->and($gl->color_hex)->toBe('#EE82EE');
});

it('is idempotent', function () {
    syncMembers($this->parliament);
    $counts = fn () => [
        Person::query()->count(),
        CouncilMembership::query()->count(),
        CouncilMembership::query()->whereNotNull('seat_number')->count(),
    ];
    $first = $counts();

    $run = syncMembers(FakeParliament::make());

    expect($counts())->toBe($first)
        ->and($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->stats['council_memberships']['deleted'])->toBe(0);
});

it('removes mandates that no longer exist upstream', function () {
    syncMembers($this->parliament);
    $stale = CouncilMembership::factory()->create(['person_id' => Person::query()->value('id')]);

    syncMembers(FakeParliament::make());

    expect(CouncilMembership::query()->find($stale->id))->toBeNull();
});

it('refuses to prune when the API answer looks incomplete', function () {
    syncMembers($this->parliament);
    $before = CouncilMembership::query()->count();

    $partial = FakeParliament::make()->transform('MemberCouncilHistory', function (array $body) {
        $body['d']['results'] = array_slice($body['d']['results'], 0, 50);

        return $body;
    });

    expect(fn () => syncMembers($partial))->toThrow(RuntimeException::class, 'looks incomplete');

    expect(CouncilMembership::query()->count())->toBe($before)
        ->and(SyncRun::latestOf(SyncType::Members)->status)->toBe(SyncStatus::Failed);
});

it('creates a member missing from the Person entity from the mandate', function () {
    $run = syncMembers($this->parliament->transform('Person', function (array $body) {
        $body['d']['results'] = array_values(array_filter($body['d']['results'], fn ($row) => $row['PersonNumber'] !== 4252));

        return $body;
    }));

    expect($run->stats['people']['missing_in_person'])->toBe(1)
        ->and(Person::query()->where('person_number', 4252)->value('last_name'))->toBe('Christ');
});

it('marks the run as failed when a roster check fails, but keeps the data', function () {
    $run = syncMembers($this->parliament->transform('SeatOrganisationSr', function (array $body) {
        $body['d']['results'] = array_slice($body['d']['results'], 1);

        return $body;
    }));

    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toContain('Roster checks failed')
        ->and(collect($run->stats['health']['errors'])->pluck('code')->all())->toBe(['no_seat'])
        ->and(app(Roster::class)->count(Council::SR, today()))->toBe(45);
});

it('marks the run as failed when the API is down', function () {
    Sleep::fake();
    $this->parliament->respond('Canton', Http::response('down', 503));

    expect(fn () => syncMembers($this->parliament))->toThrow(RuntimeException::class);

    $run = SyncRun::latestOf(SyncType::Members);
    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toContain('Parliament API request failed')
        ->and($run->finished_at)->not->toBeNull();
});

it('only talks to the parliament API, OpenParlData and Lobbywatch', function () {
    syncMembers($this->parliament);

    expect(collect($this->parliament->requested)->every(fn (string $url) => str_starts_with($url, 'https://ws.parlament.ch/odata.svc/')
        || str_starts_with($url, 'https://api.openparldata.ch/v1/')
        || str_starts_with($url, 'https://cms.lobbywatch.ch/data/interface/v1/json/')))->toBeTrue();
});

describe('languages (D-048)', function () {
    function language(int $personNumber): array
    {
        $person = Person::query()->where('person_number', $personNumber)->sole();

        return [$person->language, $person->language_source];
    }

    it('takes the language from OpenParlData, else from a monolingual canton', function () {
        $run = syncMembers($this->parliament);

        expect(language(4252))->toBe(['de', 'openparldata'])   // Christ, BS
            ->and(language(4168))->toBe(['fr', 'openparldata'])  // Nicolet, VD
            ->and(language(4172))->toBe([null, null])             // Salzmann, BE: bilingual canton, not in OpenParlData
            ->and($run->stats['languages']['openparldata'])->toBeGreaterThan(100)
            ->and($run->stats['languages']['canton'])->toBeGreaterThan(0);
    });

    it('uses the canton for monolingual cantons', function () {
        syncMembers($this->parliament);

        $tessin = Person::query()
            ->where('language_source', 'canton')
            ->whereHas('councilMemberships.canton', fn ($q) => $q->where('abbreviation', 'TI'))
            ->first();

        expect($tessin?->language)->toBe('it');
    });

    it('never overwrites a language set by an admin', function () {
        syncMembers($this->parliament);
        Person::query()->where('person_number', 4172)->update(['language' => 'de', 'language_source' => 'admin']);

        syncMembers(FakeParliament::make());

        expect(language(4172))->toBe(['de', 'admin']);
    });

    it('keeps OpenParlData languages when OpenParlData is down', function () {
        syncMembers($this->parliament);
        Sleep::fake();

        $run = syncMembers(FakeParliament::make()->respond('OpenParlData', Http::response('down', 503)));

        expect($run->status)->toBe(SyncStatus::Succeeded)
            ->and($run->stats['languages'])->toHaveKey('openparldata_error')
            ->and(language(4252))->toBe(['de', 'openparldata']);
    });
});
