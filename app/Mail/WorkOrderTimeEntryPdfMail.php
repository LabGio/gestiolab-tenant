<?php

namespace App\Mail;

use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkOrderTimeEntryPdfMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly WorkOrder $workOrder,
        public readonly WorkOrderTimeEntry $timeEntry,
        public readonly string $pdfContent,
        public readonly string $filename,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Registrazione WorkOrder ' . $this->workOrder->context_reference,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.work_orders.time_entry_pdf',
            with: [
                'workOrder' => $this->workOrder,
                'timeEntry' => $this->timeEntry,
            ],
        );
    }

    /**
     * @return array<int,Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdfContent, $this->filename)
                ->withMime('application/pdf'),
        ];
    }
}
