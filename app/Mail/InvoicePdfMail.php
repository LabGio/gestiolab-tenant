<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoicePdfMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Invoice $invoice,
        public readonly string $pdfContent,
        public readonly string $filename,
    ) {
    }

    public function envelope(): Envelope
    {
        $number = $this->invoice->invoice_number ?: (string) $this->invoice->id;

        return new Envelope(
            subject: 'Fattura ' . $number,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.invoices.invoice_pdf',
            with: [
                'invoice' => $this->invoice,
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
