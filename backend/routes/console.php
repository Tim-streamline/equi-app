<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('media:prune-chunks')->hourly();

Schedule::command('library:refresh-access')->everyMinute()->withoutOverlapping();

Schedule::command('protocols:send-phase-reminders')->everyMinute()->withoutOverlapping();

Schedule::command('credits:maintain')->hourly()->withoutOverlapping();

Schedule::command('credits:send-expiry-reminders')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('credits:grant-test-monthly')->hourly()->withoutOverlapping();

Schedule::command('intakes:send-submission-notifications')->everyMinute()->withoutOverlapping();

Schedule::command('mail:send-customer-notifications')->everyMinute()->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::call(fn () => DB::table('pending_registrations')->where('expires_at', '<=', now())->delete())->hourly();

Schedule::command('intakes:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('notifications:send-browser-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('evaluations:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
