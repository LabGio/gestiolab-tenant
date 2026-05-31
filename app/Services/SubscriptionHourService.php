<?php

namespace App\Services;

use App\Models\CustomerSubscription;
use App\Models\Ticket;
use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SubscriptionHourService
{
    public function allocateMinutes(CustomerSubscription $subscription, Ticket $ticket, int $minutes, ?string $description = null, ?int $userId = null)
    {
        $resolvedUserId = $userId ?? Auth::id();
        if (!$resolvedUserId) {
            throw new \RuntimeException('Utente non autenticato.');
        }

        DB::transaction(function () use ($subscription, $ticket, $minutes, $description, $resolvedUserId) {
            $subscription->loadMissing('subscription');

            // Safety: evita scalatura su abbonamenti scaduti per data
            if ($subscription->end_date && Carbon::today()->gt(Carbon::parse($subscription->end_date))) {
                if ($subscription->status === 'active') {
                    $subscription->status = 'expired';
                    $subscription->save();
                }

                throw new \RuntimeException('Abbonamento scaduto: impossibile registrare ore.');
            }

            if ($subscription->isFlatRate()) {
                $ticket->workLogs()->create([
                    'user_id' => $resolvedUserId,
                    'minutes' => $minutes,
                    'included_minutes' => $minutes,
                    'extra_minutes' => 0,
                    'deferred_minutes' => 0,
                    'description' => $description ?: 'Lavoro registrato',
                ]);

                $ticket->recalculateWorkedMinutes();

                return;
            }

            $available = $subscription->remaining_minutes;
            $limit = $subscription->negative_minutes_limit;

            $extraBillingMode = $subscription->extra_billing_mode ?? 'invoice_immediate';

            // Ore incluse
            $included = min($minutes, max($available - $limit, 0));

            // Aggiorno residuo
            $subscription->remaining_minutes -= $included;
            $subscription->save();

            // Ore extra
            $extra = $minutes - $included;

            $workLogExtra = 0;
            $workLogDeferred = 0;

            if ($extra > 0) {
                if ($extraBillingMode === 'defer_to_next_subscription') {
                    $subscription->deferred_minutes = (int) ($subscription->deferred_minutes ?? 0) + $extra;
                    $subscription->save();
                    $workLogDeferred = $extra;
                } else {
                    $ticket->extra_minutes += $extra;
                    $workLogExtra = $extra;
                }
            }

            // Salvataggio work log dettagliato
            $ticket->workLogs()->create([
                'user_id' => $resolvedUserId,
                'minutes' => $minutes,
                'included_minutes' => $included,
                'extra_minutes' => $workLogExtra,
                'deferred_minutes' => $workLogDeferred,
                'description' => $description ?: 'Lavoro registrato',
            ]);

            $ticket->recalculateWorkedMinutes();
        });
    }

    public function allocateWorkOrderTimeEntry(Ticket $ticket, WorkOrderTimeEntry $timeEntry): void
    {
        $minutes = (int) ($timeEntry->minutes ?? 0);
        if ($minutes <= 0) {
            $timeEntry->forceFill([
                'included_minutes' => 0,
                'extra_minutes' => 0,
                'deferred_minutes' => 0,
            ])->save();

            return;
        }

        $ticket->loadMissing('subscription');

        DB::transaction(function () use ($ticket, $timeEntry, $minutes) {
            $subscription = $ticket->subscription;

            if (!$subscription) {
                $timeEntry->forceFill([
                    'included_minutes' => 0,
                    'extra_minutes' => $minutes,
                    'deferred_minutes' => 0,
                ])->save();

                $ticket->recalculateWorkedMinutes();

                return;
            }

            $subscription->loadMissing('subscription');

            if ($subscription->status !== 'active') {
                throw new \RuntimeException('L’abbonamento associato non è attivo.');
            }

            if ($subscription->end_date && Carbon::today()->gt(Carbon::parse($subscription->end_date))) {
                if ($subscription->status === 'active') {
                    $subscription->status = 'expired';
                    $subscription->save();
                }

                throw new \RuntimeException('L’abbonamento associato è scaduto.');
            }

            if ($subscription->isFlatRate()) {
                $timeEntry->forceFill([
                    'included_minutes' => $minutes,
                    'extra_minutes' => 0,
                    'deferred_minutes' => 0,
                ])->save();

                $ticket->recalculateWorkedMinutes();

                return;
            }

            $available = (int) $subscription->remaining_minutes;
            $limit = (int) $subscription->negative_minutes_limit;
            $extraBillingMode = $subscription->extra_billing_mode ?? 'invoice_immediate';

            $included = min($minutes, max($available - $limit, 0));

            $subscription->remaining_minutes -= $included;

            $extra = $minutes - $included;
            $entryExtra = 0;
            $entryDeferred = 0;

            if ($extra > 0) {
                if ($extraBillingMode === 'defer_to_next_subscription') {
                    $subscription->deferred_minutes = (int) ($subscription->deferred_minutes ?? 0) + $extra;
                    $entryDeferred = $extra;
                } else {
                    $entryExtra = $extra;
                }
            }

            $subscription->save();

            $timeEntry->forceFill([
                'included_minutes' => $included,
                'extra_minutes' => $entryExtra,
                'deferred_minutes' => $entryDeferred,
            ])->save();

            $ticket->recalculateWorkedMinutes();
        });
    }

    public function releaseWorkOrderTimeEntry(Ticket $ticket, WorkOrderTimeEntry $timeEntry): void
    {
        $ticket->loadMissing('subscription');

        DB::transaction(function () use ($ticket, $timeEntry): void {
            $subscription = $ticket->subscription;

            if ($subscription && $subscription->tracksHours()) {
                $subscription->remaining_minutes = (int) $subscription->remaining_minutes + (int) ($timeEntry->included_minutes ?? 0);
                $subscription->deferred_minutes = max(
                    0,
                    (int) ($subscription->deferred_minutes ?? 0) - (int) ($timeEntry->deferred_minutes ?? 0)
                );
                $subscription->save();
            }

            $timeEntry->forceFill([
                'included_minutes' => 0,
                'extra_minutes' => 0,
                'deferred_minutes' => 0,
            ])->saveQuietly();

            $ticket->recalculateWorkedMinutes();
        });
    }

    public function syncWorkOrderTimeEntry(WorkOrder $workOrder, WorkOrderTimeEntry $timeEntry): void
    {
        $owner = $workOrder->workOrderable;

        if (!$owner instanceof Ticket) {
            return;
        }

        $this->releaseWorkOrderTimeEntry($owner, $timeEntry);

        if (!$timeEntry->trashed()) {
            $this->allocateWorkOrderTimeEntry($owner, $timeEntry);
        }
    }
}
