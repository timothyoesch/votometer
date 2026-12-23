<?php

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Models\SyncRun;
use App\Models\User;
use App\Notifications\SyncTakesLong;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->retired = User::factory()->create(['is_super_admin' => true, 'deactivated_at' => now()]);
    $this->user = User::factory()->create();
});

function syncRun(int $startedMinutesAgo, ?int $finishedMinutesAgo = null): SyncRun
{
    return SyncRun::query()->create([
        'type' => SyncType::Affairs,
        'status' => $finishedMinutesAgo === null ? SyncStatus::Running : SyncStatus::Succeeded,
        'started_at' => now()->subMinutes($startedMinutesAgo),
        'finished_at' => $finishedMinutesAgo === null ? null : now()->subMinutes($finishedMinutesAgo),
    ]);
}

it('tells active super admins once when a sync runs longer than 15 minutes', function () {
    $slow = syncRun(16);
    syncRun(10);

    $this->artisan('votometer:watch-syncs')->assertSuccessful();
    $this->artisan('votometer:watch-syncs')->assertSuccessful();

    Notification::assertSentTo($this->admin, SyncTakesLong::class, fn (SyncTakesLong $n) => $n->run->is($slow) && $n->minutes === 16);
    Notification::assertCount(1);
    Notification::assertNotSentTo([$this->retired, $this->user], SyncTakesLong::class);
    expect($slow->refresh()->slow_notified_at)->not->toBeNull();
});

it('also tells them about a run that finished after more than 15 minutes, between two checks', function () {
    syncRun(25, 3);
    syncRun(30, 20);
    syncRun(14, 1);

    $this->artisan('votometer:watch-syncs')->assertSuccessful();

    Notification::assertSentTo($this->admin, SyncTakesLong::class, fn (SyncTakesLong $n) => $n->minutes === 22);
    Notification::assertCount(1);
});

it('leaves runs older than a day alone', function () {
    syncRun(60 * 25);

    $this->artisan('votometer:watch-syncs')->assertSuccessful();

    Notification::assertNothingSent();
});

it('names the sync, its duration and links to it in the admin', function () {
    $run = syncRun(17);
    $mail = (new SyncTakesLong($run, 17))->toMail($this->admin);

    expect($mail->subject)->toBe('Synchronisierung dauert lange: Verfolgte Geschäfte')
        ->and($mail->introLines[0])->toContain('läuft seit 17 Minuten')
        ->and($mail->introLines[1])->toContain('Nach 30 Minuten')
        ->and($mail->actionUrl)->toEndWith("/admin/sync-runs/{$run->id}");
});

it('is scheduled every five minutes', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'votometer:watch-syncs'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('*/5 * * * *');
});
