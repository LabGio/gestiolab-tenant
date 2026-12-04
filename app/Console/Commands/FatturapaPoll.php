<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Jobs\PollFatturapaNotifications;
use App\Models\FatturapaNotification;
use App\Models\TenantFatturapaSettings;
use Illuminate\Console\Command;

class FatturapaPoll extends Command
{
    use RunsForTenant;

    protected $signature = 'fatturapa:poll {--tenant= : ID azienda} {--queue : Dispatch the polling job on the queue instead of running inline}';

    protected $description = 'Esegue il polling del Pool FatturaPA e registra le notifiche nel DB';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant(null, function (): int {
            if (!TenantFatturapaSettings::current()->getRawOriginal('api_key')) {
                $this->error('Chiave FatturaPA aziendale non configurata.');
                return self::FAILURE;
            }

            $before = FatturapaNotification::count();
            $job = new PollFatturapaNotifications(app(\App\Services\TenantContext::class)->current()->id);

            if ($this->option('queue')) {
                dispatch($job);
                $this->info('Job di polling dispatchato in coda.');
                return self::SUCCESS;
            }

            $job->handle();

            $after = FatturapaNotification::count();
            $this->info('Polling completato.');
            $this->line('Notifiche nuove: ' . max(0, $after - $before));

            return self::SUCCESS;
        });
    }
}
