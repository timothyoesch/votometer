<?php

use App\Filament\Resources\ParliamentSessions\Pages\ManageParliamentSessions;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Models\Parliament\ParliamentSession;
use App\Models\User;
use App\Parliament\SessionCalendar;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeParliament;

// «Sessionen» in the admin panel (D-096).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 10:00'));
    $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
});

function odataSession(): ParliamentSession
{
    return ParliamentSession::query()->create([
        'parl_id' => 5216, 'source' => ParliamentSession::SOURCE_ODATA,
        'name' => 'Wintersession 2026', 'start_date' => '2026-11-30', 'end_date' => '2026-12-18',
    ]);
}

it('brings the published sessions of 2027 and 2028 along', function () {
    expect(ParliamentSession::query()->where('source', 'manual')->count())->toBe(10)
        ->and(app(SessionCalendar::class)->isSessionDay(CarbonImmutable::parse('2027-03-01')))->toBeTrue()
        ->and(app(SessionCalendar::class)->isSessionDay(CarbonImmutable::parse('2027-03-20')))->toBeFalse();
});

it('is only for super admins', function () {
    $this->actingAs(User::factory()->withTwoFactor()->create())->get('/admin/parliament-sessions')->assertForbidden();

    $html = $this->actingAs($this->admin)->get('/admin/parliament-sessions')->assertOk()->getContent();
    expect($html)->toContain('Sessionen')->not->toContain('ß');
});

it('adds a session that then counts as a session day, with an audit entry', function () {
    $this->actingAs($this->admin);

    Livewire::test(ManageParliamentSessions::class)
        ->callAction('create', ['name' => 'Sondersession Januar 2027', 'start_date' => '2027-01-18', 'end_date' => '2027-01-20'])
        ->assertHasNoFormErrors();

    $session = ParliamentSession::query()->where('name', 'Sondersession Januar 2027')->sole();
    expect($session->isManual())->toBeTrue()
        ->and($session->parl_id)->toBeNull()
        ->and(app(SessionCalendar::class)->isSessionDay(CarbonImmutable::parse('2027-01-19')))->toBeTrue()
        ->and(Activity::query()->where('event', 'parliament.session_created')->sole()->properties['session_id'])->toBe($session->id);
});

it('refuses a last day before the first', function () {
    $this->actingAs($this->admin);

    Livewire::test(ManageParliamentSessions::class)
        ->callAction('create', ['name' => 'Falsch', 'start_date' => '2027-01-20', 'end_date' => '2027-01-18'])
        ->assertHasFormErrors(['end_date']);
});

it('edits and deletes sessions entered by hand', function () {
    $this->actingAs($this->admin);
    $session = ParliamentSession::query()->where('name', 'Sondersession 2027')->sole();

    Livewire::test(ManageParliamentSessions::class)
        ->callAction(TestAction::make('edit')->table($session), ['name' => 'Sondersession 2027', 'start_date' => '2027-04-19', 'end_date' => '2027-04-22'])
        ->assertHasNoFormErrors();
    expect($session->refresh()->end_date->toDateString())->toBe('2027-04-22');

    Livewire::test(ManageParliamentSessions::class)
        ->callAction(TestAction::make('delete')->table($session));
    expect(ParliamentSession::query()->whereKey($session->id)->exists())->toBeFalse()
        ->and(Activity::query()->whereIn('event', ['parliament.session_updated', 'parliament.session_deleted'])->count())->toBe(2);
});

it('keeps sessions from Curia Vista read-only', function () {
    $this->actingAs($this->admin);
    $session = odataSession();

    Livewire::test(ManageParliamentSessions::class)
        ->assertActionHidden(TestAction::make('edit')->table($session))
        ->assertActionHidden(TestAction::make('delete')->table($session));
});

it('leaves sessions entered by hand alone when it syncs', function () {
    FakeParliament::make()->fake();
    $manual = ParliamentSession::query()->where('source', 'manual')->count();

    SyncTopicsJob::dispatchSync();
    SyncTopicsJob::dispatchSync();

    expect(ParliamentSession::query()->where('source', 'manual')->count())->toBe($manual)
        ->and(ParliamentSession::query()->where('source', 'odata')->count())->toBe(3);
});
