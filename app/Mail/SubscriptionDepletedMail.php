<?php

namespace App\Mail;

use App\Models\CustomerSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionDepletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CustomerSubscription $customerSubscription)
    {
        $this->customerSubscription->loadMissing(['customer', 'subscription']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Abbonamento esaurito',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.subscriptions.depleted',
            with: [
                'cs' => $this->customerSubscription,
            ]
        );
    }
}
