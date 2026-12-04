<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class AgendaItemReminder extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'agenda_item_id',
        'offset_minutes',
        'sent_email_at',
        'last_email_error',
    ];

    protected $casts = [
        'sent_email_at' => 'datetime',
    ];

    public function agendaItem(): BelongsTo
    {
        return $this->belongsTo(AgendaItem::class);
    }

    public function scopeNotMissedDuringSuspension(Builder $query): void
    {
        $query->whereNotExists(function ($query): void {
            $query->selectRaw('1')->from('tenant_missed_agenda_reminders')
                ->whereColumn('tenant_missed_agenda_reminders.reminder_id', 'agenda_item_reminders.id');
        });
    }

    public function dueAt(): ?CarbonInterface
    {
        if (!$this->agendaItem?->scheduled_at) {
            return null;
        }

        return $this->agendaItem->scheduled_at->copy()->subMinutes((int) $this->offset_minutes);
    }

    public function dueAtLocal(): ?CarbonInterface
    {
        return $this->dueAt()?->setTimezone(AgendaItem::displayTimezone());
    }
}
