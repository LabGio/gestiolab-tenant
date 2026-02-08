<?php

namespace App\Mail;

use App\Models\Quote;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class QuotePdfMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Quote $quote,
        public readonly string $pdfContent,
        public readonly string $filename,
    ) {
    }

    public function envelope(): Envelope
    {
        $number = $this->quote->quote_number ?: (string) $this->quote->id;

        return new Envelope(
            subject: 'Preventivo ' . $number,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.quotes.quote_pdf',
            with: [
                'quote' => $this->quote,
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
