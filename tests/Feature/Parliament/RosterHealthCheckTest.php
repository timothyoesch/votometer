<?php

use App\Enums\Council;
use App\Models\Parliament\Canton;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\ParlGroupMembership;
use App\Models\Parliament\Party;
use App\Models\Parliament\PartyMembership;
use App\Models\Parliament\Person;
use App\Parliament\RosterHealthCheck;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->day = CarbonImmutable::parse('2026-12-12');
    $this->group = ParlGroup::query()->create(['parl_number' => 1, 'code' => 'X', 'abbreviation' => 'X', 'name_de' => 'X', 'active' => true]);
    $this->party = Party::query()->create(['parl_number' => 1, 'name_de' => 'X']);
    $this->canton = fn (string $abbr) => Canton::query()->firstOrCreate(['abbreviation' => $abbr], ['parl_number' => crc32($abbr) % 100000, 'name_de' => $abbr]);
});

/**
 * A complete member: mandate, parl group, party.
 */
function member(Council $council, Canton $canton, string $start = '2023-12-04', ?string $end = null, ?int $seat = 1, ?Person $person = null): CouncilMembership
{
    $person ??= Person::factory()->create();

    foreach ([[ParlGroupMembership::class, 'parl_group_id', ParlGroup::query()->value('id')], [PartyMembership::class, 'party_id', Party::query()->value('id')]] as [$model, $key, $id]) {
        $model::query()->firstOrCreate(['person_id' => $person->id, $key => $id], ['parl_id' => (string) Str::uuid(), 'start_date' => '2000-01-01']);
    }

    return CouncilMembership::factory()->create([
        'person_id' => $person->id,
        'council' => $council,
        'canton_id' => $canton->id,
        'start_date' => $start,
        'end_date' => $end,
        'seat_number' => $seat,
    ]);
}

function codes(array $messages): array
{
    return collect($messages)->pluck('code')->all();
}

it('accepts a small consistent roster and reports the open seats', function () {
    member(Council::SR, ($this->canton)('ZH'), seat: 1);
    member(Council::SR, ($this->canton)('ZH'), seat: 2);

    $report = app(RosterHealthCheck::class)->check($this->day);

    expect($report['errors'])->toBe([])
        ->and($report['councils']['SR']['active'])->toBe(2)
        ->and($report['councils']['SR']['open_seats'])->toBe(44)
        // 44 open seats but no recent departures: worth a hint, not an error.
        ->and(codes($report['warnings']))->toContain('vacancies_unexplained', 'no_president');
});

it('limits SR seats per canton, one for former half cantons', function () {
    member(Council::SR, ($this->canton)('BS'), seat: 1);
    member(Council::SR, ($this->canton)('BS'), seat: 2);
    foreach ([3, 4, 5] as $seat) {
        member(Council::SR, ($this->canton)('BE'), seat: $seat);
    }

    $errors = app(RosterHealthCheck::class)->check($this->day)['errors'];

    expect($errors)->toContain(
        ['code' => 'too_many_for_canton', 'council' => 'SR', 'canton' => 'BS', 'count' => 2, 'limit' => 1],
        ['code' => 'too_many_for_canton', 'council' => 'SR', 'canton' => 'BE', 'count' => 3, 'limit' => 2],
    );
});

it('finds members without parl group, party, canton or seat', function () {
    $person = Person::factory()->create();
    CouncilMembership::factory()->create(['person_id' => $person->id, 'council' => Council::NR, 'seat_number' => null]);

    $codes = codes(app(RosterHealthCheck::class)->check($this->day)['errors']);

    expect($codes)->toContain('no_parl_group', 'no_party', 'no_canton', 'no_seat');
});

it('finds duplicate seats, double mandates and members of both councils', function () {
    $zh = ($this->canton)('ZH');
    $a = member(Council::NR, $zh, seat: 7);
    member(Council::NR, $zh, seat: 7);
    member(Council::SR, $zh, seat: 1, person: $a->person);
    member(Council::NR, $zh, start: '2025-01-01', seat: 8, person: $a->person);

    $codes = codes(app(RosterHealthCheck::class)->check($this->day)['errors']);

    expect($codes)->toContain('seat_used_twice', 'several_mandates', 'in_both_councils');
});

it('pairs departures with successors from the same canton', function () {
    $zh = ($this->canton)('ZH');
    $ti = ($this->canton)('TI');

    // ZH: left in spring, successor started the next day → no vacancy.
    member(Council::NR, $zh, end: '2026-04-26', seat: null);
    member(Council::NR, $zh, start: '2026-04-27', seat: 1);
    // TI: left last week, nobody yet → vacancy.
    $gone = member(Council::NR, $ti, end: '2026-12-09', seat: null);
    // A successor from another canton does not fill the TI seat.
    member(Council::NR, ($this->canton)('BE'), start: '2026-12-10', seat: 2);
    member(Council::NR, ($this->canton)('BE'), end: '2026-12-09', seat: null);

    $vacancies = app(RosterHealthCheck::class)->check($this->day)['councils']['NR']['vacancies'];

    expect($vacancies)->toHaveCount(1)
        ->and($vacancies[0]['canton'])->toBe('TI')
        ->and($vacancies[0]['person_number'])->toBe($gone->person->person_number);
});

it('does not count a new mandate of the same person as a departure', function () {
    $zh = ($this->canton)('ZH');
    $old = member(Council::NR, $zh, start: '2019-12-02', end: '2026-01-31', seat: null);
    member(Council::NR, $zh, start: '2026-02-01', seat: 1, person: $old->person);

    expect(app(RosterHealthCheck::class)->check($this->day)['councils']['NR']['vacancies'])->toBe([]);
});

it('lists announced departures and arrivals', function () {
    $zh = ($this->canton)('ZH');
    member(Council::NR, $zh, end: '2026-12-31', seat: 1);
    member(Council::NR, $zh, start: '2027-01-01', seat: null);

    $upcoming = app(RosterHealthCheck::class)->check($this->day)['councils']['NR']['upcoming'];

    expect(collect($upcoming)->pluck('type')->all())->toBe(['leaves', 'joins'])
        ->and(collect($upcoming)->pluck('date')->all())->toBe(['2026-12-31', '2027-01-01']);
});

it('normalises both colour formats', function (?string $input, ?string $expected) {
    expect(ParlGroup::normalizeColor($input))->toBe($expected);
})->with([
    'ParlGroup' => ['0x0094EB', '#0094EB'],
    'lower case' => ['0xd2d22d', '#D2D22D'],
    'Voting ARGB' => ['#FF00BFFF', '#00BFFF'],
    'already fine' => ['#89BA2C', '#89BA2C'],
    'null' => [null, null],
    'empty' => ['  ', null],
    'invalid' => ['red', null],
]);
