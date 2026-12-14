<?php

use App\Jobs\Parliament\SyncAffairsJob;
use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncPortraitsJob;
use App\Jobs\Parliament\SyncTopicsJob;
use Illuminate\Support\Facades\Schedule;

// Parliament data (PLAN.md §5). Times are Europe/Zurich, outside session hours.
Schedule::job(new SyncTopicsJob)->dailyAt('02:30')->name('parliament:topics');
Schedule::job(new SyncParliamentMembersJob)->dailyAt('02:45')->name('parliament:members');
Schedule::job(new SyncPortraitsJob)->weeklyOn(0, '04:00')->name('parliament:portraits');
Schedule::job(new SyncAffairsJob)->dailyAt('03:15')->name('parliament:affairs');

Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Encrypted backup before the nightly syncs (docs/deploy.md).
Schedule::command('votometer:backup')->dailyAt('01:30')->environments('production');
