<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\PollFatturapaNotifications;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Assistance notifications / maintenance
Schedule::command('assistance:notify-subscriptions')
    ->dailyAt('08:00')
    ->withoutOverlapping();

Schedule::command('assistance:expire-subscriptions')
    ->dailyAt('07:50')
    ->withoutOverlapping();

Schedule::command('agenda:send-reminder-emails')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// The tenant-aware dispatcher is implemented in block 8; the scheduler is blocked during transition.
Schedule::job(new PollFatturapaNotifications())->everyFiveMinutes()->withoutOverlapping();
