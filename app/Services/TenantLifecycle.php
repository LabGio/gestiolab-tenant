<?php

namespace App\Services;

use App\Models\AgendaItem;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class TenantLifecycle
{
    public function changeStatus(int $tenantId, string $status): void
    {
        if (!in_array($status, [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED], true)) {
            throw new InvalidArgumentException('Stato azienda non valido.');
        }

        app(TenantAutomationRecovery::class)->withLock($tenantId, 'agenda-reminders', function () use ($tenantId, $status): void {
            DB::transaction(function () use ($tenantId, $status): void {
                $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
                $expected = $status === Tenant::STATUS_ACTIVE ? Tenant::STATUS_SUSPENDED : Tenant::STATUS_ACTIVE;
                if ($tenant->status !== $expected) {
                    throw new TenantAutomationRecoveryException('Lo stato aziendale è cambiato; aggiornare la pagina.');
                }

                if ($status === Tenant::STATUS_ACTIVE) {
                    $this->recordMissedReminders($tenantId);
                }
                $tenant->update(['status' => $status]);
                Log::info('Stato aziendale aggiornato dalla piattaforma', [
                    'tenant_id' => $tenantId,
                    'status' => $status,
                    'platform_account_id' => auth('platform')->id(),
                ]);
            });
        });
    }

    private function recordMissedReminders(int $tenantId): void
    {
        $reactivatedAt = now();
        DB::table('agenda_item_reminders as reminders')
            ->join('agenda_items as items', function ($join): void {
                $join->on('items.id', '=', 'reminders.agenda_item_id')
                    ->on('items.tenant_id', '=', 'reminders.tenant_id');
            })
            ->where('reminders.tenant_id', $tenantId)
            ->whereNull('reminders.sent_email_at')
            ->where('items.status', AgendaItem::STATUS_OPEN)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('tenant_missed_agenda_reminders as missed')
                    ->whereColumn('missed.reminder_id', 'reminders.id');
            })
            ->select('reminders.id', 'reminders.agenda_item_id', 'reminders.offset_minutes', 'items.scheduled_at')
            ->orderBy('reminders.id')
            ->chunkById(500, function ($reminders) use ($tenantId, $reactivatedAt): void {
                $missed = [];
                foreach ($reminders as $reminder) {
                    $dueAt = Carbon::parse($reminder->scheduled_at, config('app.timezone'))->subMinutes($reminder->offset_minutes);
                    if ($dueAt->lessThanOrEqualTo($reactivatedAt)) {
                        $missed[] = [
                            'tenant_id' => $tenantId,
                            'agenda_item_id' => $reminder->agenda_item_id,
                            'reminder_id' => $reminder->id,
                            'due_at' => $dueAt,
                            'created_at' => $reactivatedAt,
                            'updated_at' => $reactivatedAt,
                        ];
                    }
                }
                if ($missed !== []) {
                    DB::table('tenant_missed_agenda_reminders')->insert($missed);
                }
            }, 'reminders.id', 'id');
    }
}
