<?php

namespace App\Services;

use App\Mail\AgendaReminderMail;
use App\Models\AgendaItem;
use App\Models\AgendaItemReminder;
use App\Models\Agent;
use App\Models\User;
use App\Models\Worker;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AgendaService
{
    public function syncReminders(AgendaItem $agendaItem, array $offsets): void
    {
        $offsets = collect($offsets)
            ->map(fn ($value) => (int) $value)
            ->filter(fn ($value) => array_key_exists($value, AgendaItem::REMINDER_PRESETS))
            ->unique()
            ->sort()
            ->values();

        $existing = $agendaItem->reminders()->pluck('id', 'offset_minutes');
        $keepIds = [];

        foreach ($offsets as $offset) {
            if ($existing->has($offset)) {
                $keepIds[] = $existing[$offset];
                continue;
            }

            $keepIds[] = $agendaItem->reminders()->create([
                'offset_minutes' => $offset,
            ])->id;
        }

        $agendaItem->reminders()->when(!empty($keepIds), fn ($query) => $query->whereNotIn('id', $keepIds), fn ($query) => $query)->delete();
    }

    public function createNextRecurringItem(AgendaItem $agendaItem): ?AgendaItem
    {
        if (!$agendaItem->repeats() || $agendaItem->status !== AgendaItem::STATUS_COMPLETED) {
            return null;
        }

        if ($agendaItem->recurrenceChild()->exists()) {
            return null;
        }

        $nextScheduledAt = $agendaItem->nextOccurrenceScheduledAt();
        if (!$nextScheduledAt) {
            return null;
        }

        $nextAgendaItem = new AgendaItem([
            'subject_id' => $agendaItem->subject_id,
            'customer_name' => $agendaItem->customer_name,
            'reason' => $agendaItem->reason,
            'notes' => $agendaItem->notes,
            'scheduled_at' => $nextScheduledAt,
            'due_at' => $agendaItem->nextOccurrenceDueAt(),
            'status' => AgendaItem::STATUS_OPEN,
            'recurrence_frequency' => $agendaItem->recurrence_frequency,
            'visibility_scope' => $agendaItem->visibility_scope,
            'assigned_agent_id' => $agendaItem->assigned_agent_id,
            'assigned_worker_id' => $agendaItem->assigned_worker_id,
            'send_login_alert' => $agendaItem->send_login_alert,
            'send_email' => $agendaItem->send_email,
            'created_by_type' => $agendaItem->created_by_type,
            'created_by_id' => $agendaItem->created_by_id,
            'updated_by_type' => $agendaItem->updated_by_type,
            'updated_by_id' => $agendaItem->updated_by_id,
            'recurrence_parent_id' => $agendaItem->id,
        ]);
        $nextAgendaItem->save();

        $this->syncReminders($nextAgendaItem, $agendaItem->reminders()->pluck('offset_minutes')->all());

        return $nextAgendaItem;
    }

    public function buildLoginAlertForAdmin(User $user): ?string
    {
        if (!$user->hasRole('admin')) {
            return null;
        }

        $items = $this->filterDueLoginAlertItems(
            AgendaItem::query()->with(['customer', 'reminders' => fn ($query) => $query->notMissedDuringSuspension()])->where('status', AgendaItem::STATUS_OPEN)->where('send_login_alert', true)
        );

        return $this->formatLoginAlertMessage($items);
    }

    public function buildLoginAlertForAgent(Agent $agent): ?string
    {
        $items = $this->filterDueLoginAlertItems(
            AgendaItem::query()
                ->with(['customer', 'reminders' => fn ($query) => $query->notMissedDuringSuspension()])
                ->where('status', AgendaItem::STATUS_OPEN)
                ->where('send_login_alert', true)
                ->visibleToAgent($agent)
        );

        return $this->formatLoginAlertMessage($items);
    }

    public function buildLoginAlertForWorker(Worker $worker): ?string
    {
        $items = $this->filterDueLoginAlertItems(
            AgendaItem::query()
                ->with(['customer', 'reminders' => fn ($query) => $query->notMissedDuringSuspension()])
                ->where('status', AgendaItem::STATUS_OPEN)
                ->where('send_login_alert', true)
                ->visibleToWorker($worker)
        );

        return $this->formatLoginAlertMessage($items);
    }

    public function sendDueReminderEmails(bool $dryRun = false): array
    {
        $counts = [
            'due' => 0,
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        $dueReminders = $this->dueEmailReminders();

        foreach ($dueReminders as $reminder) {
            $counts['due']++;

            $agendaItem = $reminder->agendaItem;
            if (!$agendaItem || !$agendaItem->isOpen()) {
                $counts['skipped']++;
                continue;
            }

            $recipients = $this->resolveEmailRecipients($agendaItem);
            if ($recipients === []) {
                $counts['skipped']++;
                continue;
            }

            if ($dryRun) {
                $counts['sent']++;
                continue;
            }

            try {
                foreach ($recipients as $recipient) {
                    app(ReliableTenantMail::class)->send(
                        'agenda.reminder', $reminder->id, $recipient['email'],
                        fn () => Mail::to($recipient['email'])->send(new AgendaReminderMail($agendaItem, $reminder)),
                        perRecipient: true,
                    );
                }

                $reminder->forceFill([
                    'sent_email_at' => now(),
                    'last_email_error' => null,
                ])->save();

                $counts['sent']++;
            } catch (\Throwable $e) {
                $counts['failed']++;
                $reminder->forceFill([
                    'last_email_error' => 'Invio non riuscito o esito incerto; verificare con la piattaforma.',
                ])->save();

                Log::warning('Impossibile inviare reminder agenda', [
                    'agenda_item_id' => $agendaItem->id,
                    'agenda_item_reminder_id' => $reminder->id,
                    'exception' => class_basename($e),
                ]);
            }
        }

        return $counts;
    }

    /**
     * @return Collection<int, AgendaItemReminder>
     */
    public function dueEmailReminders(): Collection
    {
        $now = now();

        return AgendaItemReminder::query()
            ->with(['agendaItem.customer', 'agendaItem.assignedAgent', 'agendaItem.assignedWorker'])
            ->whereNull('sent_email_at')
            ->notMissedDuringSuspension()
            ->whereHas('agendaItem', function (Builder $query) {
                $query->where('status', AgendaItem::STATUS_OPEN)
                    ->where('send_email', true);
            })
            ->get()
            ->filter(function (AgendaItemReminder $reminder) use ($now) {
                $dueAt = $reminder->dueAt();

                return $dueAt && $dueAt->lessThanOrEqualTo($now);
            })
            ->values();
    }

    /**
     * @return array<int, array{email:string,name:string}>
     */
    public function resolveEmailRecipients(AgendaItem $agendaItem): array
    {
        $context = app(\App\Services\TenantContext::class);
        $context->assertTenant((int) $agendaItem->tenant_id);
        $tenantId = $context->current()->getKey();
        $recipients = [];

        foreach (User::role('admin')->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name', 'email']) as $user) {
            if (trim((string) $user->email) === '') {
                continue;
            }

            $recipients[$user->email] = [
                'email' => $user->email,
                'name' => $user->name,
            ];
        }

        if (in_array($agendaItem->visibility_scope, [AgendaItem::VISIBILITY_ADMIN_AGENTS, AgendaItem::VISIBILITY_EVERYONE], true)) {
            foreach (Agent::query()->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']) as $agent) {
                if (trim((string) $agent->email) === '') {
                    continue;
                }

                $recipients[$agent->email] = [
                    'email' => $agent->email,
                    'name' => $agent->name,
                ];
            }
        }

        if (in_array($agendaItem->visibility_scope, [AgendaItem::VISIBILITY_ADMIN_WORKERS, AgendaItem::VISIBILITY_EVERYONE], true)) {
            foreach (Worker::query()->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']) as $worker) {
                if (trim((string) $worker->email) === '') {
                    continue;
                }

                $recipients[$worker->email] = [
                    'email' => $worker->email,
                    'name' => $worker->name,
                ];
            }
        }

        if ($agendaItem->visibility_scope === AgendaItem::VISIBILITY_ADMIN_AGENT && $agendaItem->assignedAgent?->email) {
            $recipients[$agendaItem->assignedAgent->email] = [
                'email' => $agendaItem->assignedAgent->email,
                'name' => $agendaItem->assignedAgent->name,
            ];
        }

        if ($agendaItem->visibility_scope === AgendaItem::VISIBILITY_ADMIN_WORKER && $agendaItem->assignedWorker?->email) {
            $recipients[$agendaItem->assignedWorker->email] = [
                'email' => $agendaItem->assignedWorker->email,
                'name' => $agendaItem->assignedWorker->name,
            ];
        }

        return array_values($recipients);
    }

    /**
     * @param  Builder<AgendaItem>  $query
     * @return Collection<int, AgendaItem>
     */
    private function filterDueLoginAlertItems(Builder $query): Collection
    {
        $now = now();

        return $query
            ->where('scheduled_at', '<=', $now->copy()->addDays(2))
            ->get()
            ->filter(function (AgendaItem $agendaItem) use ($now) {
                return $agendaItem->reminders->contains(function (AgendaItemReminder $reminder) use ($agendaItem, $now) {
                    $dueAt = $agendaItem->scheduled_at?->copy()->subMinutes((int) $reminder->offset_minutes);

                    return $dueAt && $dueAt->lessThanOrEqualTo($now);
                });
            })
            ->sortBy('scheduled_at')
            ->values();
    }

    /**
     * @param  Collection<int, AgendaItem>  $items
     */
    private function formatLoginAlertMessage(Collection $items): ?string
    {
        if ($items->isEmpty()) {
            return null;
        }

        $preview = $items->take(3)->map(function (AgendaItem $item) {
            $customer = $item->customer_display_name ?: 'Cliente non specificato';

            return $customer . ' - ' . $item->reason . ' (' . $item->scheduled_at?->format('d/m H:i') . ')';
        })->implode(', ');

        $suffix = $items->count() > 3 ? ' e altri ' . ($items->count() - 3) . ' impegni.' : '.';

        return 'Hai ' . $items->count() . ' impegni con reminder attivo: ' . $preview . $suffix;
    }
}
