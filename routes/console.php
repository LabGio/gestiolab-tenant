<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\PollFatturapaNotifications;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Assistance notifications / maintenance
if (config('features.assistance')) {
    Schedule::command('assistance:notify-subscriptions')
        ->dailyAt('08:00')
        ->withoutOverlapping();

    Schedule::command('assistance:expire-subscriptions')
        ->dailyAt('07:50')
        ->withoutOverlapping();
}

    if (config('features.agenda')) {
        Schedule::command('agenda:send-reminder-emails')
        ->everyFiveMinutes()
        ->withoutOverlapping();
    }

// FatturaPA polling (Pool events: active + passive)
if ((config('features.fatturapa_send') || config('fatturapa.passive.enabled')) && config('fatturapa.polling.enabled')) {
    $intervalSeconds = (int) config('fatturapa.polling.interval', 300);
    $minutes = max(1, (int) ceil($intervalSeconds / 60));
    $cron = '*/' . $minutes . ' * * * *';

    Schedule::job(new PollFatturapaNotifications())
        ->cron($cron)
        ->withoutOverlapping();
}
