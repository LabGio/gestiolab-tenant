<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PassiveInvoicesDownloadAllReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public readonly string $correlationId,
        public readonly array $context,
    ) {
    }

    public function envelope(): Envelope
    {
        $appName = config('app.name');
        $downloadedCount = data_get($this->context, 'report.downloaded_count', 0);
        $errorsCount = data_get($this->context, 'report.errors_count', 0);

        $subject = sprintf(
            '[%s] Passive invoices download-all: %s scaricate%s (%s)',
            $appName,
            $downloadedCount,
            $errorsCount ? ' / ' . $errorsCount . ' errori' : '',
            $this->correlationId,
        );

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.passive-invoices.download-all-report',
            with: [
                'correlationId' => $this->correlationId,
                'context' => $this->context,
            ],
        );
    }
}
