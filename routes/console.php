<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('garage:send-reminders')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('garage:backup')->dailyAt('02:00')->withoutOverlapping()
    ->onFailure(fn () => logger()->error('The nightly backup failed. Check free disk space and storage/app/backups.'));
