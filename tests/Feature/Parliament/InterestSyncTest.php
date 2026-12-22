<?php

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Parliament\LobbywatchGuest;
use App\Models\Parliament\LobbywatchInterest;
use App\Models\Parliament\Person;
use App\Models\Parliament\PersonInterest;
use App\Models\SyncRun;
use App\Parliament\Lobbywatch;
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

function syncInterests(FakeParliament $parliament): SyncRun
{
    $parliament->fake();
    SyncParliamentMembersJob::dispatchSync();

    return SyncRun::latestOf(SyncType::Members);
}

function personNumbered(int $number): Person
{
    return Person::query()->where('person_number', $number)->sole();
}

it('syncs the Interessenbindungen of the register (D-100)', function () {
    $run = syncInterests($this->parliament);

    $jositsch = personNumbered(3891);
    $first = $jositsch->interests->first();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->stats['person_interests'])->toMatchArray(['fetched' => 45, 'upserted' => 45, 'deleted' => 0])
        ->and($jositsch->interests)->toHaveCount(25)
        ->and(personNumbered(4252)->interests)->toHaveCount(10)
        ->and($jositsch->interests->pluck('sort_order')->all())->toBe($jositsch->interests->pluck('sort_order')->sort()->values()->all())
        ->and($first->organisation)->not->toBeEmpty()
        ->and($first->parl_id)->toMatch('/^[0-9a-f-]{36}$/');
});

it('stores legal form, body, function and whether a tie is paid', function () {
    syncInterests($this->parliament);

    $tie = PersonInterest::query()->where('organisation', 'Hadia Medical Swiss')->sole();

    expect($tie->legal_form)->toBe('Verein')
        ->and($tie->body)->toBe('Patronat')
        ->and($tie->function)->toBe('Präsident(in)')
        ->and($tie->paid)->toBeFalse()
        ->and($tie->date_from?->toDateString())->toBe('2024-06-01')
        ->and($tie->role())->toBe('Patronat, Präsident(in)');
});

it('leaves «Keine Angaben» out of the role', function () {
    $tie = new PersonInterest(['body' => 'Keine Angaben', 'function' => 'Mitglied']);

    expect($tie->role())->toBe('Mitglied')
        ->and((new PersonInterest(['body' => 'Keine Angaben']))->role())->toBeNull();
});

it('deletes ties the register no longer lists, and is idempotent', function () {
    syncInterests($this->parliament);
    $ids = PersonInterest::query()->orderBy('id')->pluck('id')->all();

    $run = syncInterests(FakeParliament::make());
    expect(PersonInterest::query()->orderBy('id')->pluck('id')->all())->toBe($ids)
        ->and($run->stats['person_interests']['deleted'])->toBe(0);

    $run = syncInterests(FakeParliament::make()->transform('PersonInterest', function (array $body) {
        $body['d'] = array_values(array_filter($body['d'], fn (array $row) => $row['InterestName'] !== 'Hadia Medical Swiss'));

        return $body;
    }));

    expect($run->stats['person_interests']['deleted'])->toBe(1)
        ->and(PersonInterest::query()->where('organisation', 'Hadia Medical Swiss')->exists())->toBeFalse();
});

it('skips ties of people who never sat in the NR or SR', function () {
    $run = syncInterests($this->parliament->transform('PersonInterest', function (array $body) {
        $body['d'][] = [...$body['d'][0], 'ID' => '00000000-0000-0000-0000-000000000001', 'PersonNumber' => 999999];

        return $body;
    }));

    expect($run->stats['person_interests']['fetched'])->toBe(46)
        ->and(PersonInterest::query()->count())->toBe(45);
});

it('maps members to their Lobbywatch profile by person number', function () {
    $run = syncInterests($this->parliament);

    expect($run->stats['lobbywatch']['mapping'])->toEqual(['fetched' => 4, 'mapped' => 4, 'cleared' => 0])
        ->and(personNumbered(3891)->lobbywatch_id)->toBe(125)
        ->and(personNumbered(3891)->lobbywatch_url)->toBe('https://daten.lobbywatch.ch/de/parlamentarier/125')
        ->and(personNumbered(4172)->lobbywatch_id)->toBeNull();
});

it('falls back to a Lobbywatch search by name', function () {
    syncInterests($this->parliament);

    expect(personNumbered(4172)->lobbywatch_url)->toBe('https://daten.lobbywatch.ch/de/search?term=Werner%20Salzmann')
        ->and(personNumbered(3891)->biography_url)->toBe('https://www.parlament.ch/de/biografie/name/3891');
});

it('clears a mapping Lobbywatch no longer lists', function () {
    syncInterests($this->parliament);

    $run = syncInterests(FakeParliament::make()->respond('Lobbywatch:parlamentarier', Http::response([
        'success' => true, 'count' => 1, 'data' => [['id' => '125', 'parlament_biografie_id' => '3891']],
    ])));

    expect($run->stats['lobbywatch']['mapping'])->toEqual(['fetched' => 1, 'mapped' => 1, 'cleared' => 3])
        ->and(personNumbered(4252)->lobbywatch_id)->toBeNull()
        // Their ties go with the mapping.
        ->and(LobbywatchInterest::query()->where('person_id', personNumbered(4252)->id)->exists())->toBeFalse();
});

it('syncs Lobbywatch\'s current ties with its classification', function () {
    $run = syncInterests($this->parliament);
    $jositsch = personNumbered(3891);

    expect($run->stats['lobbywatch']['interests'])->toMatchArray(['fetched' => 94, 'upserted' => 92, 'deleted' => 0])
        ->and(LobbywatchInterest::query()->where('person_id', $jositsch->id)->count())->toBe(80)
        ->and(LobbywatchInterest::query()->where('person_id', $jositsch->id)->where('effectiveness', 'hoch')->count())->toBe(2);

    $tie = LobbywatchInterest::query()->where('organisation', 'PolyReg Allg. Selbstregulierungs-Verein')->sole();

    expect($tie->legal_form)->toBe('Verein')
        ->and($tie->role())->toBe('Vorstand, Präsident*in')
        ->and($tie->branch)->toBe('Staatspolitik/Staatswirtschaft')
        ->and($tie->lobby_group)->toBe('Aufsichtsgremien')
        ->and($tie->compensation)->toBe(1)
        ->and($tie->date_from?->toDateString())->toBe('2022-01-01');
});

it('treats undocumented negative compensation as unknown', function () {
    syncInterests($this->parliament->transform('Lobbywatch:interessenbindung_liste', function (array $body) {
        $body['data'][0]['verguetung'] = '-1';

        return $body;
    }));

    expect(LobbywatchInterest::query()->where('lobbywatch_id', 3286)->value('compensation'))->toBeNull();
});

it('lists badge holders with their current mandates', function () {
    $run = syncInterests($this->parliament);
    $guests = LobbywatchGuest::query()->where('person_id', personNumbered(3891)->id)->get()->keyBy('name');

    expect($run->stats['lobbywatch']['guests'])->toMatchArray(['guests' => 11, 'deleted' => 0])
        ->and($guests)->toHaveCount(7)
        ->and($guests['Michael, Anna-Lea']->function)->toBe('Persönliche/r Mitarbeiter/in')
        ->and(collect($guests['Zünd, Christian']->mandates)->pluck('organisation')->all())
        ->not->toContain('SIZ AG') // ended 2024
        ->toContain('examen.ch AG');
});

it('removes badge holders Lobbywatch no longer lists', function () {
    syncInterests($this->parliament);

    $run = syncInterests(FakeParliament::make()->transform('Lobbywatch:zutrittsberechtigung_mit_mandaten', function (array $body) {
        $body['data'] = array_values(array_filter($body['data'], fn (array $row) => $row['zutrittsberechtigung_name'] !== 'Zünd, Christian'));

        return $body;
    }));

    expect($run->stats['lobbywatch']['guests']['deleted'])->toBe(1)
        ->and(LobbywatchGuest::query()->where('name', 'Zünd, Christian')->exists())->toBeFalse();
});

it('keeps Lobbywatch data and succeeds when Lobbywatch is down', function () {
    Sleep::fake();
    syncInterests($this->parliament);

    $run = syncInterests(FakeParliament::make()->respond('Lobbywatch', Http::response('down', 503)));

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->stats['lobbywatch']['error'])->toContain('Lobbywatch API request failed')
        ->and(personNumbered(3891)->lobbywatch_id)->toBe(125)
        ->and(LobbywatchInterest::query()->count())->toBe(92);
});

it('treats an empty Lobbywatch answer as an error', function () {
    syncInterests($this->parliament);

    $run = syncInterests(FakeParliament::make()->respond('Lobbywatch:interessenbindung_liste', Http::response(
        ['success' => false, 'count' => 0, 'message' => '0 record(s) found', 'data' => null],
    )));

    expect($run->stats['lobbywatch']['error'])->toBe('Unexpected Lobbywatch response from relation/interessenbindung_liste/flat/list.')
        ->and(LobbywatchInterest::query()->count())->toBe(92);
});

it('formats Lobbywatch roles and compensation', function () {
    expect(Lobbywatch::role('mitglied', 'mitglied'))->toBe('Mitglied')
        ->and(Lobbywatch::role('geschaeftsfuehrend', null))->toBe('Geschäftsführung')
        ->and(Lobbywatch::role(null, null))->toBeNull()
        ->and(Lobbywatch::compensation(null))->toBeNull()
        ->and(Lobbywatch::compensation(0))->toBe('ehrenamtlich')
        ->and(Lobbywatch::compensation(1))->toBe('bezahlt')
        ->and(Lobbywatch::compensation(12500))->toBe('CHF 12’500 pro Jahr');
});
