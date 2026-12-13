<?php

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Filament\Resources\ParlGroups\Pages\ManageParlGroups;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\SyncRuns\Pages\ListSyncRuns;
use App\Jobs\Parliament\SyncJob;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Models\Parliament\ParlGroup;
use App\Models\Parliament\Person;
use App\Models\SyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 09:00'));
    FakeParliament::make()->fake();
    SyncParliamentMembersJob::dispatchSync();
    $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create());
});

it('renders the parliament pages and the dashboard without ß', function (string $url) {
    $html = $this->get($url)->assertOk()->getContent();

    expect($html)->not->toContain('ß');
})->with([
    '/admin',
    '/admin/people',
    '/admin/parl-groups',
    '/admin/topics',
    '/admin/sync-runs',
]);

it('shows the vacancy on the dashboard', function () {
    $this->get('/admin')->assertSee('45 von 46 Sitzen besetzt')->assertSee('Marco Chiesa');
});

it('lists today\'s members by default and filters by council', function () {
    $christ = Person::query()->where('person_number', 4252)->sole();
    $chiesa = Person::query()->where('person_number', 4159)->sole();

    Livewire::test(ListPeople::class)
        ->searchTable('Christ')
        ->assertCanSeeTableRecords([$christ])
        ->filterTable('council', 'SR')
        ->assertCanNotSeeTableRecords([$christ])
        ->resetTableFilters()
        ->searchTable('Chiesa')
        ->assertCanNotSeeTableRecords([$chiesa])
        ->filterTable('active_today', false)
        ->assertCanSeeTableRecords([$chiesa]);
});

it('shows a person with memberships and the portrait credit', function () {
    $christ = Person::query()->where('person_number', 4252)->sole();
    $christ->update(['portrait_path' => "portraits/{$christ->person_id_code}.jpg"]);

    $this->get(ViewPerson::getUrl(['record' => $christ]))
        ->assertOk()
        ->assertSee('Katja Christ')
        ->assertSee('© ParlCH')
        ->assertSee($christ->portrait_source_url, escape: false);
});

it('offers no way to edit parliament data', function () {
    $this->get('/admin/people/create')->assertNotFound();
    $this->get('/admin/topics')->assertDontSee('Neues Thema');
});

it('lets admins override a parl group colour', function () {
    $gl = ParlGroup::query()->where('code', 'GL')->sole();

    Livewire::test(ManageParlGroups::class)
        ->callAction(TestAction::make('edit')->table($gl), ['color_override' => '#a6cf42'])
        ->assertHasNoFormErrors();

    expect($gl->refresh()->color)->toBe('#A6CF42')
        ->and(Activity::query()->where('event', 'parl_group.color_changed')->exists())->toBeTrue();
});

it('starts a sync from the admin panel', function () {
    Queue::fake();

    Livewire::test(ListSyncRuns::class)->callAction('start_members');

    Queue::assertPushed(SyncParliamentMembersJob::class, fn (SyncJob $job) => $job->triggeredBy === auth()->id());
    expect(Activity::query()->where('event', 'parliament.sync_started')->exists())->toBeTrue();
});

it('does not start a sync that is already running', function () {
    Queue::fake();
    SyncRun::query()->create(['type' => SyncType::Members, 'status' => SyncStatus::Running, 'started_at' => now()]);

    Livewire::test(ListSyncRuns::class)->callAction('start_members')->assertNotified(__('parliament.sync.actions.already_running'));

    Queue::assertNothingPushed();
});

it('shows a run with its roster report', function () {
    $run = SyncRun::latestOf(SyncType::Members);

    $this->get("/admin/sync-runs/{$run->id}")
        ->assertOk()
        ->assertSee('Ständerat: 45 von 46 Sitzen besetzt')
        ->assertSee('TI: Sitz von Marco Chiesa (ausgeschieden am 09.12.2026) ist vakant');
});

it('keeps the parliament pages away from normal users', function () {
    $this->actingAs(User::factory()->withTwoFactor()->create())->get('/admin/people')->assertForbidden();
});

it('answers 404 instead of 500 for non-numeric record keys', function (string $url) {
    $this->get($url)->assertNotFound();
})->with([
    '/admin/people/create',
    '/admin/people/abc',
    '/admin/sync-runs/abc',
    '/admin/users/abc/edit',
    '/portraits/abc',
]);

it('lets admins set a member\'s language by hand', function () {
    $salzmann = Person::query()->where('person_number', 4172)->sole();

    Livewire::test(ViewPerson::class, ['record' => $salzmann->getRouteKey()])
        ->callAction('setLanguage', ['language' => 'de'])
        ->assertNotified();

    expect($salzmann->refresh()->only('language', 'language_source'))->toBe(['language' => 'de', 'language_source' => 'admin'])
        ->and(Activity::query()->where('event', 'person.language_set')->exists())->toBeTrue();

    Livewire::test(ViewPerson::class, ['record' => $salzmann->getRouteKey()])->callAction('setLanguage', ['language' => '']);
    expect($salzmann->refresh()->language_source)->toBeNull();
});
