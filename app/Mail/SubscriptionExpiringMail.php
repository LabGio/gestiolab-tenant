<?php

namespace App\Mail;

use App\Models\CustomerSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionExpiringMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly CustomerSubscription $customerSubscription,
        public readonly int $daysThreshold,
    ) {
        $this->customerSubscription->loadMissing(['customer', 'subscription']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Abbonamento in scadenza',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.subscriptions.expiring',
            with: [
                'cs' => $this->customerSubscription,
                'daysThreshold' => $this->daysThreshold,
            ]
        );
    }
}
