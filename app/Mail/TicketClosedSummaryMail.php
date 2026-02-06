<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketClosedSummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<string,mixed> $summary
     */
    public function __construct(
        public readonly Ticket $ticket,
        public readonly array $summary,
        public readonly ?Invoice $invoice = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Chiusura ticket #' . $this->ticket->id,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.tickets.closed_summary',
            with: [
                'ticket' => $this->ticket,
                'summary' => $this->summary,
                'invoice' => $this->invoice,
            ]
        );
    }
}
