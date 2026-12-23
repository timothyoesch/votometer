<?php

use App\Jobs\Parliament\SyncAffairsJob;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncPortraitsJob;
use App\Jobs\Parliament\SyncTopicsJob;
use App\Parliament\SessionCalendar;
use Illuminate\Support\Facades\Schedule;

// Parliament data (PLAN.md §5). Times are Europe/Zurich, outside session hours.
Schedule::job(new SyncTopicsJob)->dailyAt('02:30')->name('parliament:topics');
Schedule::job(new SyncParliamentMembersJob)->dailyAt('02:45')->name('parliament:members');
Schedule::job(new SyncPortraitsJob)->weeklyOn(0, '04:00')->name('parliament:portraits');
Schedule::job(new SyncAffairsJob)->dailyAt('03:15')->name('parliament:affairs');

// On session days, every two hours during the sittings (D-094).
[$from, $to] = (array) config('votometer.parliament.session_sync_hours', [8, 20]);
Schedule::job(new SyncAffairsJob)->cron("0 {$from}-{$to}/2 * * *")->name('parliament:affairs-session')
    ->when(fn () => app(SessionCalendar::class)->isSessionDay());

Schedule::command('horizon:snapshot')->everyFiveMinutes();
// Mail the super admins when a sync takes too long (D-113).
Schedule::command('votometer:watch-syncs')->everyFiveMinutes()->withoutOverlapping();
// Public subscriptions (D-109): after the syncs.
Schedule::command('votometer:notify-subscribers')->hourlyAt(40)->withoutOverlapping();
// Trash, exports and deleted workspaces (D-111).
Schedule::command('votometer:purge')->dailyAt('04:30')->withoutOverlapping();
// The daily digest (D-107).
Schedule::command('votometer:digest')->dailyAt('07:00')->timezone('Europe/Zurich')->withoutOverlapping();

// Encrypted backup before the nightly syncs (docs/deploy.md).
Schedule::command('votometer:backup')->dailyAt('01:30')->environments('production');
