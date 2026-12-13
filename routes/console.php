<?php

use App\Jobs\Parliament\SyncParliamentMembersJob;
use App\Jobs\Parliament\SyncPortraitsJob;
use App\Jobs\Parliament\SyncTopicsJob;
use Illuminate\Support\Facades\Schedule;

// Parliament data (PLAN.md §5). Times are Europe/Zurich, outside session hours.
Schedule::job(new SyncTopicsJob)->dailyAt('02:30')->name('parliament:topics');
Schedule::job(new SyncParliamentMembersJob)->dailyAt('02:45')->name('parliament:members');
Schedule::job(new SyncPortraitsJob)->weeklyOn(0, '04:00')->name('parliament:portraits');

Schedule::command('horizon:snapshot')->everyFiveMinutes();
