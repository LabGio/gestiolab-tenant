<?php

namespace App\Mail;

use App\Models\AgendaItem;
use App\Models\AgendaItemReminder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AgendaReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly AgendaItem $agendaItem,
        public readonly AgendaItemReminder $reminder,
    ) {
        $this->agendaItem->loadMissing(['customer', 'assignedAgent', 'assignedWorker']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Reminder impegno agenda',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.agenda.reminder',
            with: [
                'agendaItem' => $this->agendaItem,
                'reminder' => $this->reminder,
                'dueAt' => $this->reminder->dueAtLocal(),
            ],
        );
    }
}
