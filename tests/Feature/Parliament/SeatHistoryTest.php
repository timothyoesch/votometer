<?php

use App\Enums\Council;
use App\Enums\OfficialDecision;
use App\Enums\SyncType;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\SeatAssignmentsRelationManager;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use App\Models\Parliament\SeatAssignment;
use App\Models\SyncRun;
use App\Models\User;
use App\Parliament\SeatHistory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\Support\FakeParliament;

// Seat history (D-097).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 03:00'));
    $this->parliament = FakeParliament::make()->fake()->syncMembers();
    $this->christ = Person::query()->where('person_number', 4252)->sole();   // NR seat 1
    $this->buechel = Person::query()->where('person_number', 4025)->sole();  // NR seat 4
});

/** Serve NR seats with some changed: person number => new seat, null drops the row. */
function seatsChanged(array $changes): void
{
    test()->parliament->transform('SeatOrganisationNr', function (array $body) use ($changes) {
        $rows = [];
        foreach ($body['d']['results'] as $row) {
            if (! array_key_exists($row['PersonNumber'], $changes)) {
                $rows[] = $row;
            } elseif ($changes[$row['PersonNumber']] !== null) {
                $rows[] = [...$row, 'SeatNumber' => $changes[$row['PersonNumber']]];
            }
        }
        $body['d']['results'] = $rows;

        return $body;
    })->fake();
}

function seatsOn(string $day): array
{
    return app(SeatHistory::class)->on(Council::NR, $day);
}

it('starts the history with today\'s seats, back to the start of each mandate', function () {
    $mandate = CouncilMembership::query()->where('person_id', $this->christ->id)->where('council', Council::NR)->current()->sole();
    $row = SeatAssignment::query()->where('person_id', $this->christ->id)->sole();

    expect(SeatAssignment::query()->where('council', 'NR')->count())->toBe(200)
        ->and(SeatAssignment::query()->where('council', 'SR')->count())->toBe(45)
        ->and(SeatAssignment::query()->where('backfilled', false)->count())->toBe(0)
        ->and($row->seat_number)->toBe(1)
        ->and($row->start_date->toDateString())->toBe($mandate->start_date->toDateString())
        ->and($row->end_date)->toBeNull()
        ->and(seatsOn('2024-12-20')[$this->christ->id])->toBe(1);
});

it('leaves unchanged seats alone', function () {
    $this->travel(1)->day();
    SyncParliamentMembersJob::dispatchSync();

    expect(SeatAssignment::query()->count())->toBe(245)
        ->and(SyncRun::latestOf(SyncType::Members)->stats['seats_nr'])->toMatchArray(['assigned' => 200, 'opened' => 0, 'closed' => 0]);
});

it('records a swap: the old seats until yesterday, the new ones from today', function () {
    $this->travel(1)->day();
    seatsChanged([4252 => 4, 4025 => 1]);
    SyncParliamentMembersJob::dispatchSync();

    $rows = SeatAssignment::query()->where('person_id', $this->christ->id)->orderBy('start_date')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->seat_number)->toBe(1)
        ->and($rows[0]->end_date->toDateString())->toBe('2026-12-12')
        ->and($rows[1]->seat_number)->toBe(4)
        ->and($rows[1]->start_date->toDateString())->toBe('2026-12-13')
        ->and($rows[1]->backfilled)->toBeFalse();

    expect(seatsOn('2026-12-12'))->toMatchArray([$this->christ->id => 1, $this->buechel->id => 4])
        ->and(seatsOn('2026-12-13'))->toMatchArray([$this->christ->id => 4, $this->buechel->id => 1])
        ->and(SyncRun::latestOf(SyncType::Members)->stats['seats_nr'])->toMatchArray(['opened' => 2, 'closed' => 2]);
});

it('forgets a seat seen only once on the same day', function () {
    $this->travel(1)->day();
    seatsChanged([4252 => 4, 4025 => 1]);
    SyncParliamentMembersJob::dispatchSync();
    seatsChanged([]);
    SyncParliamentMembersJob::dispatchSync();

    $rows = SeatAssignment::query()->where('person_id', $this->christ->id)->orderBy('start_date')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->end_date->toDateString())->toBe('2026-12-12')
        ->and($rows[1]->seat_number)->toBe(1)
        ->and($rows[1]->start_date->toDateString())->toBe('2026-12-13')
        ->and(seatsOn('2026-12-13')[$this->christ->id])->toBe(1);
});

it('ends the seat of someone who no longer has one', function () {
    $this->travel(1)->day();
    seatsChanged([4252 => null]);
    SyncParliamentMembersJob::dispatchSync();

    expect(seatsOn('2026-12-12'))->toHaveKey($this->christ->id)
        ->and(seatsOn('2026-12-13'))->not->toHaveKey($this->christ->id);
});

it('gives a new member their seat from the start of the mandate', function () {
    $mandate = CouncilMembership::query()->where('person_id', $this->christ->id)->current()->sole();
    SeatAssignment::query()->where('person_id', $this->christ->id)->delete();
    $this->travel(1)->day();
    SyncParliamentMembersJob::dispatchSync();

    $row = SeatAssignment::query()->where('person_id', $this->christ->id)->sole();
    expect($row->start_date->toDateString())->toBe($mandate->start_date->toDateString())
        ->and($row->backfilled)->toBeFalse();
});

it('keeps the old history when the sync fails', function () {
    $this->travel(1)->day();
    seatsChanged([4252 => 4, 4025 => 1]);
    $this->parliament->respond('SeatOrganisationSr', Http::response('down', 500))->fake();
    Sleep::fake(); // no real retry backoff

    try {
        SyncParliamentMembersJob::dispatchSync();
    } catch (Throwable) {
        // The run is marked as failed.
    }

    expect(SeatAssignment::query()->count())->toBe(245)
        ->and(seatsOn('2026-12-13')[$this->christ->id])->toBe(1)
        ->and(CouncilMembership::query()->whereNotNull('seat_number')->count())->toBe(245);
});

it('stores main committees and their short names', function () {
    $wak = Committee::query()->where('parl_number', 10)->sole();
    $sub = Committee::query()->where('parl_number', 788)->sole();

    expect($wak->abbreviation)->toBe('WAK-N')
        ->and($wak->is_subcommittee)->toBeFalse()
        ->and($wak->type)->toBe(Committee::TYPE_PERMANENT)
        ->and($sub->is_subcommittee)->toBeTrue()
        // GPK-N, for grouping Subkommissionen (D-102).
        ->and($sub->main_committee_number)->toBe(3)
        ->and($sub->mainCommittee->abbreviation)->toBe('GPK-N')
        ->and($wak->main_committee_number)->toBeNull();
});

it('shows the seat history in the admin panel, read-only', function () {
    $this->travel(1)->day();
    seatsChanged([4252 => 4, 4025 => 1]);
    SyncParliamentMembersJob::dispatchSync();
    $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create());

    $this->get(ViewPerson::getUrl(['record' => $this->christ]))->assertOk()->assertSee('Sitze');
    Livewire::test(SeatAssignmentsRelationManager::class, ['ownerRecord' => $this->christ, 'pageClass' => ViewPerson::class])
        ->assertCanSeeTableRecords(SeatAssignment::query()->where('person_id', $this->christ->id)->get())
        ->assertTableActionDoesNotExist('edit');
});

it('maps official decisions to stances as the browser does', function () {
    $table = json_decode((string) file_get_contents(base_path('tests/Fixtures/tally/decisions.json')), true);
    unset($table['_comment']);

    expect(array_keys($table))->toEqualCanonicalizing(array_map(fn (OfficialDecision $d) => $d->value, OfficialDecision::cases()));
    foreach (OfficialDecision::cases() as $decision) {
        expect($decision->stance()->value)->toBe($table[$decision->value], $decision->value);
    }
});
