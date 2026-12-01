<?php

namespace App\Console\Commands;

use App\Jobs\PollFatturapaNotifications;
use App\Models\FatturapaNotification;
use Illuminate\Console\Command;

class FatturapaPoll extends Command
{
    protected $signature = 'fatturapa:poll {--queue : Dispatch the polling job on the queue instead of running inline}';

    protected $description = 'Esegue il polling del Pool FatturaPA e registra le notifiche nel DB';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        $apiKey = (string) config('fatturapa.api_key', config('services.fatturapa.api_key', ''));
        if ($apiKey === '') {
            $this->error('FATTURAPA_API_KEY non configurata');
            return self::FAILURE;
        }

        $before = FatturapaNotification::count();

        if ($this->option('queue')) {
            dispatch(new PollFatturapaNotifications());
            $this->info('Job di polling dispatchato in coda.');
            return self::SUCCESS;
        }

        (new PollFatturapaNotifications())->handle();

        $after = FatturapaNotification::count();
        $this->info('Polling completato.');
        $this->line('Notifiche nuove: ' . max(0, $after - $before));

        return self::SUCCESS;
    }
}
