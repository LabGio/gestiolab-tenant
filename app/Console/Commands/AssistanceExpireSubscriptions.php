<?php

namespace App\Console\Commands;

use App\Models\CustomerSubscription;
use Carbon\Carbon;
use Illuminate\Console\Command;

class AssistanceExpireSubscriptions extends Command
{
    protected $signature = 'assistance:expire-subscriptions {--dry-run : Non modifica il DB}';

    protected $description = 'Marca come expired gli abbonamenti attivi con end_date nel passato.';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        $dryRun = (bool) $this->option('dry-run');
        $today = Carbon::today()->toDateString();

        $subs = CustomerSubscription::query()
            ->where('status', 'active')
            ->whereDate('end_date', '<', $today)
            ->get();

        $count = 0;
        foreach ($subs as $sub) {
            $count++;
            if (!$dryRun) {
                $sub->status = 'expired';
                $sub->save();
            }
        }

        $this->info('Expired marked: ' . $count);

        return self::SUCCESS;
    }
}
