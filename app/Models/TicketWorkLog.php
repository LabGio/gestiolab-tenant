<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketWorkLog extends Model
{
    protected $fillable = [
        'ticket_id',
        'user_id',
        'minutes',
        'description',
        'included_minutes',
        'extra_minutes',
        'deferred_minutes',
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
