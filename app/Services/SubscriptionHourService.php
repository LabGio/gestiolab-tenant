<?php

namespace App\Services;

use App\Models\CustomerSubscription;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SubscriptionHourService
{
    public function allocateMinutes(CustomerSubscription $subscription, Ticket $ticket, int $minutes, ?string $description = null)
    {
        DB::transaction(function () use ($subscription, $ticket, $minutes, $description) {
            $available = $subscription->remaining_minutes;
            $limit = $subscription->negative_minutes_limit;

            // Ore incluse
            $included = min($minutes, max($available - $limit, 0));

            // Aggiorno residuo
            $subscription->remaining_minutes -= $included;
            $subscription->save();

            // Ore extra
            $extra = $minutes - $included;
            if ($extra > 0) {
                $ticket->extra_minutes += $extra;
            }

            // Salvataggio work log dettagliato
            $ticket->workLogs()->create([
                'user_id' => Auth::id(),
                'minutes' => $minutes,
                'included_minutes' => $included,
                'extra_minutes' => $extra,
                'description' => $description ?: 'Lavoro registrato',
            ]);

            $ticket->recalculateWorkedMinutes();
        });
    }
}
