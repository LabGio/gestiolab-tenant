<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $fillable = [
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

    public function recalculateWorkedMinutes(): void
    {
        $this->worked_minutes = $this->workLogs()->sum('minutes');
        $this->extra_minutes = $this->workLogs()->sum('extra_minutes');
        $this->save();
    }
}

