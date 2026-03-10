<?php

namespace App\Mail;

use App\Models\Ddt;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DdtPdfMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Ddt $ddt,
        public readonly string $pdfContent,
        public readonly string $filename,
    ) {
    }

    public function envelope(): Envelope
    {
        $number = $this->ddt->ddt_number ?: (string) $this->ddt->id;

        return new Envelope(
            subject: 'DDT ' . $number,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.ddts.ddt_pdf',
            with: [
                'ddt' => $this->ddt,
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
