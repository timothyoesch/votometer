<?php

use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncPortraitsJob;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Models\SyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeParliament;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse(FakeParliament::FIXTURE_DAY.' 03:00')));

it('runs the member sync now and prints the roster summary', function () {
    FakeParliament::make()->fake();

    $this->artisan('votometer:parliament:sync', ['what' => 'members'])
        ->expectsOutputToContain('NR: 200 / 200')
        ->expectsOutputToContain('SR: 45 / 46')
        ->expectsOutputToContain('TI: Sitz von Marco Chiesa (ausgeschieden am 09.12.2026) ist vakant')
        ->assertSuccessful();
});

it('runs everything with "all"', function () {
    Storage::fake('local');
    FakeParliament::make()->fake();

    $this->artisan('votometer:parliament:sync')->assertSuccessful();

    expect(SyncRun::query()->orderBy('id')->pluck('type')->map->value->all())->toBe(['topics', 'members', 'portraits', 'affairs']);
});

it('puts the jobs on the sync queue with --queue', function () {
    Queue::fake();

    $this->artisan('votometer:parliament:sync', ['what' => 'all', '--queue' => true])->assertSuccessful();

    Queue::assertPushedOn('sync', SyncTopicsJob::class);
    Queue::assertPushedOn('sync', SyncParliamentMembersJob::class);
    Queue::assertPushedOn('sync', SyncPortraitsJob::class);
});

it('rejects an unknown selection', function () {
    $this->artisan('votometer:parliament:sync', ['what' => 'votes'])->assertExitCode(2);
});

it('schedules the nightly syncs', function () {
    $names = collect(app(Schedule::class)->events())->map->description->filter()->values()->all();

    expect($names)->toContain('parliament:topics', 'parliament:members', 'parliament:portraits', 'parliament:affairs');
});

it('opens Horizon to super admins only', function () {
    $this->get('/horizon')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get('/horizon')->assertForbidden();
    $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->get('/horizon')->assertOk();
});
