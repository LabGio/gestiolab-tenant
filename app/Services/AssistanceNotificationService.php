<?php

namespace App\Services;

use App\Mail\SubscriptionDepletedMail;
use App\Mail\SubscriptionExpiringMail;
use App\Mail\SubscriptionLowRemainingMail;
use App\Mail\TicketClosedSummaryMail;
use App\Models\CustomerSubscription;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TenantAssistanceSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AssistanceNotificationService
{
    /**
     * Invia al cliente una mail di riepilogo chiusura ticket.
     */
    public function sendTicketClosedSummary(Ticket $ticket, ?Invoice $invoice = null): void
    {
        $ticket = Ticket::query()->with(['customer', 'subscription.subscription', 'workOrder.timeEntries'])
            ->findOrFail($ticket->getKey());
        if ($invoice) {
            $invoice = Invoice::query()->findOrFail($invoice->getKey());
        }

        $email = (string) ($ticket->customer?->email ?? '');
        if (trim($email) === '') {
            return;
        }

        $summary = $this->buildTicketSummary($ticket, $invoice);

        try {
            Mail::to($email)->send(new TicketClosedSummaryMail($ticket, $summary, $invoice));
        } catch (\Throwable $e) {
            Log::warning('Impossibile inviare mail chiusura ticket', [
                'ticket_id' => $ticket->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function buildTicketSummary(Ticket $ticket, ?Invoice $invoice = null): array
    {
        $timeEntries = $ticket->workOrder?->timeEntries ?? collect();

        $totalMinutes = (int) $timeEntries->sum('minutes');
        $includedMinutes = (int) $timeEntries->sum('included_minutes');
        $extraMinutes = (int) $timeEntries->sum('extra_minutes');
        $deferredMinutes = (int) $timeEntries->sum('deferred_minutes');

        $hasSubscription = (bool) $ticket->subscription;

        $settings = TenantAssistanceSettings::current();
        $calloutFee = (float) $settings->callout_fee;
        $calloutIncludedMinutes = (int) $settings->callout_included_minutes;
        $hourlyRate = (float) $settings->hourly_rate;

        $billedMinutes = 0;
        if ($hasSubscription) {
            $billedMinutes = $extraMinutes;
        } else {
            $billedMinutes = max(0, $totalMinutes - $calloutIncludedMinutes);
        }

        return [
            'total_minutes' => $totalMinutes,
            'included_minutes' => $includedMinutes,
            'extra_minutes' => $extraMinutes,
            'deferred_minutes' => $deferredMinutes,
            'billed_minutes' => $billedMinutes,
            'has_subscription' => $hasSubscription,
            'callout_fee' => $calloutFee,
            'callout_included_minutes' => $calloutIncludedMinutes,
            'hourly_rate' => $hourlyRate,
            'invoice_id' => $invoice?->id,
            'invoice_total' => $invoice ? (float) $invoice->total : null,
            'remaining_minutes' => $ticket->subscription && $ticket->subscription->tracksHours()
                ? (int) $ticket->subscription->remaining_minutes
                : null,
            'subscription_deferred_minutes' => $ticket->subscription ? (int) ($ticket->subscription->deferred_minutes ?? 0) : null,
        ];
    }

    /**
     * Notifica abbonamenti in scadenza e/o con minuti bassi/esauriti.
     *
     * @return array{expired:int,expiring:int,low:int,depleted:int,failed:int}
     */
    public function notifySubscriptions(bool $dryRun = false): array
    {
        $today = Carbon::today();
        $settings = TenantAssistanceSettings::current();
        $expiringDays = (int) $settings->expiring_days_threshold;
        $lowThreshold = (int) $settings->remaining_minutes_low_threshold;
        $expiringUntil = $today->copy()->addDays($expiringDays);

        $counts = [
            'expired' => 0,
            'expiring' => 0,
            'low' => 0,
            'depleted' => 0,
            'failed' => 0,
        ];

        // Expired-by-date (safety maintenance): mark as expired
        $expired = CustomerSubscription::query()
            ->where('status', 'active')
            ->whereDate('end_date', '<', $today->toDateString())
            ->get();

        foreach ($expired as $sub) {
            $counts['expired']++;
            if (!$dryRun) {
                $sub->status = 'expired';
                $sub->save();
            }
        }

        // Depleted (<= 0)
        $depleted = CustomerSubscription::query()
            ->with('customer', 'subscription')
            ->whereHas('subscription', function ($query) {
                $query->where(function ($subscriptionQuery) {
                    $subscriptionQuery
                        ->where('type', Subscription::TYPE_HOURLY)
                        ->orWhereNull('type');
                });
            })
            ->where('status', 'active')
            ->where('remaining_minutes', '<=', 0)
            ->whereNull('notified_depleted_at')
            ->get();

        foreach ($depleted as $sub) {
            $email = (string) ($sub->customer?->email ?? '');
            if (trim($email) === '') {
                continue;
            }

            $counts['depleted']++;
            if ($dryRun) {
                continue;
            }

            try {
                app(ReliableTenantMail::class)->send(
                    'assistance.depleted', $sub->id, $email,
                    fn () => Mail::to($email)->send(new SubscriptionDepletedMail($sub)),
                );
                $sub->notified_depleted_at = now();
                $sub->save();
            } catch (\Throwable $e) {
                $counts['failed']++;
                Log::warning('Impossibile inviare mail abbonamento esaurito', [
                    'customer_subscription_id' => $sub->id,
                    'exception' => class_basename($e),
                ]);
            }
        }

        // Low remaining (<= threshold and > 0)
        if ($lowThreshold > 0) {
            $low = CustomerSubscription::query()
                ->with('customer', 'subscription')
                ->whereHas('subscription', function ($query) {
                    $query->where(function ($subscriptionQuery) {
                        $subscriptionQuery
                            ->where('type', Subscription::TYPE_HOURLY)
                            ->orWhereNull('type');
                    });
                })
                ->where('status', 'active')
                ->where('remaining_minutes', '>', 0)
                ->where('remaining_minutes', '<=', $lowThreshold)
                ->whereNull('notified_low_remaining_at')
                ->get();

            foreach ($low as $sub) {
                $email = (string) ($sub->customer?->email ?? '');
                if (trim($email) === '') {
                    continue;
                }

                $counts['low']++;
                if ($dryRun) {
                    continue;
                }

                try {
                    app(ReliableTenantMail::class)->send(
                        'assistance.low', $sub->id, $email,
                        fn () => Mail::to($email)->send(new SubscriptionLowRemainingMail($sub)),
                    );
                    $sub->notified_low_remaining_at = now();
                    $sub->save();
                } catch (\Throwable $e) {
                    $counts['failed']++;
                    Log::warning('Impossibile inviare mail abbonamento minuti bassi', [
                        'customer_subscription_id' => $sub->id,
                        'exception' => class_basename($e),
                    ]);
                }
            }
        }

        // Expiring (end_date within threshold)
        $expiring = CustomerSubscription::query()
            ->with('customer', 'subscription')
            ->where('status', 'active')
            ->whereDate('end_date', '>=', $today->toDateString())
            ->whereDate('end_date', '<=', $expiringUntil->toDateString())
            ->whereNull('notified_expiring_at')
            ->get();

        foreach ($expiring as $sub) {
            $email = (string) ($sub->customer?->email ?? '');
            if (trim($email) === '') {
                continue;
            }

            $counts['expiring']++;
            if ($dryRun) {
                continue;
            }

            try {
                app(ReliableTenantMail::class)->send(
                    'assistance.expiring', $sub->id, $email,
                    fn () => Mail::to($email)->send(new SubscriptionExpiringMail($sub, $expiringDays)),
                );
                $sub->notified_expiring_at = now();
                $sub->save();
            } catch (\Throwable $e) {
                $counts['failed']++;
                Log::warning('Impossibile inviare mail abbonamento in scadenza', [
                    'customer_subscription_id' => $sub->id,
                    'exception' => class_basename($e),
                ]);
            }
        }

        return $counts;
    }
}
