<?php

namespace App\Services;

use App\Models\CustomerSubscription;
use App\Models\Subscription;

class CustomerSubscriptionRenewalService
{
    /**
     * Applica le regole di rinnovo tra una vecchia assegnazione e una nuova.
     *
     * - expiration_policy=rollover: trasferisce i minuti rimanenti (solo se positivi)
     * - expiration_policy=expire: non trasferisce minuti
     * - deferred_minutes: scala dal nuovo pacchetto (può portare il residuo in negativo)
     */
    public function applyRenewal(CustomerSubscription $previous, CustomerSubscription $next): void
    {
        if ($previous->customer_id !== $next->customer_id) {
            throw new \InvalidArgumentException('Rinnovo non valido: clienti diversi.');
        }

        $previous->loadMissing('subscription');
        $next->loadMissing('subscription');

        $rolloverMinutes = 0;
        if (($previous->expiration_policy ?? 'expire') === 'rollover') {
            $rolloverMinutes = max((int) $previous->remaining_minutes, 0);
        }

        $deferredMinutes = max((int) ($previous->deferred_minutes ?? 0), 0);

        $next->remaining_minutes = (int) $next->remaining_minutes + $rolloverMinutes - $deferredMinutes;
        $next->save();

        if ($deferredMinutes > 0) {
            $previous->deferred_minutes = 0;
            $previous->save();
        }
    }

    /**
     * Crea una nuova assegnazione abbonamento calcolando end_date e remaining_minutes iniziale.
     *
     * @param array{customer_id:int,subscription_id:int,start_date:\Carbon\CarbonInterface,monthly_hours:int,remaining_minutes:int,negative_minutes_limit:int,extra_billing_mode:string,expiration_policy:string,status:string} $payload
     */
    public function buildNewAssignment(array $payload, Subscription $plan): CustomerSubscription
    {
        $startDate = $payload['start_date']->copy()->startOfDay();
        $endDate = $startDate->copy()->addMonths((int) ($plan->duration_months ?? 12))->subDay();

        $monthlyHours = (int) ($payload['monthly_hours'] ?? $plan->monthly_hours);
        $remainingMinutes = (int) ($payload['remaining_minutes'] ?? ($monthlyHours * 60));

        return new CustomerSubscription([
            'customer_id' => (int) $payload['customer_id'],
            'subscription_id' => (int) $payload['subscription_id'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'monthly_hours' => $monthlyHours,
            'remaining_minutes' => $remainingMinutes,
            'deferred_minutes' => 0,
            'negative_minutes_limit' => (int) ($payload['negative_minutes_limit'] ?? -120),
            'extra_billing_mode' => (string) ($payload['extra_billing_mode'] ?? 'invoice_immediate'),
            'expiration_policy' => (string) ($payload['expiration_policy'] ?? 'expire'),
            'status' => (string) ($payload['status'] ?? 'active'),
            'notified_expiring_at' => null,
            'notified_depleted_at' => null,
            'notified_low_remaining_at' => null,
        ]);
    }
}
