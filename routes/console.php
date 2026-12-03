<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\PollFatturapaNotifications;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tenants:dispatch-automations')
    ->everyMinute()
    ->withoutOverlapping();

// The tenant-aware dispatcher is implemented in block 8; the scheduler is blocked during transition.
Schedule::job(new PollFatturapaNotifications())->everyFiveMinutes()->withoutOverlapping();
