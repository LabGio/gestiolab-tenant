<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Ticket extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'customer_subscription_id',
        'invoice_id',
        'title',
        'description',
        'status',
        'worked_minutes',
        'extra_minutes',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription()
    {
        return $this->belongsTo(CustomerSubscription::class, 'customer_subscription_id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function workLogs()
    {
        return $this->hasMany(TicketWorkLog::class);
    }

    public function workOrder(): MorphOne
    {
        return $this->morphOne(WorkOrder::class, 'workOrderable', 'work_orderable_type', 'work_orderable_id');
    }

    public function recalculateWorkedMinutes(): void
    {
        $workOrder = $this->relationLoaded('workOrder')
            ? $this->workOrder
            : $this->workOrder()->first();

        $this->worked_minutes = $workOrder
            ? (int) $workOrder->timeEntries()->sum('minutes')
            : 0;

        $this->extra_minutes = $workOrder
            ? (int) $workOrder->timeEntries()->sum('extra_minutes')
            : 0;

        $this->save();
    }

    public function getDeferredMinutesTotalAttribute(): int
    {
        $workOrder = $this->relationLoaded('workOrder')
            ? $this->workOrder
            : $this->workOrder()->first();

        if (!$workOrder) {
            return 0;
        }

        if ($workOrder->relationLoaded('timeEntries')) {
            return (int) $workOrder->timeEntries->sum('deferred_minutes');
        }

        return (int) $workOrder->timeEntries()->sum('deferred_minutes');
    }
}

