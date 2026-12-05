<?php

namespace App\Support;

use Illuminate\Mail\Events\MessageSending;
use RuntimeException;

class LocalBrowserTest
{
    public static function mailIsSafe(): bool
    {
        $mailer = config('mail.default');
        if ($mailer === 'array') {
            $recipient = config('local_browser_test.mail_recipient');

            return config('mail.mailers.array.transport') === 'array'
                && ($recipient === null || $recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false);
        }

        return $mailer === 'local_test'
            && config('mail.mailers.local_test.transport') === 'smtp'
            && !config('mail.mailers.local_test.url')
            && config('mail.mailers.local_test.host') === '127.0.0.1'
            && filter_var(config('local_browser_test.mail_recipient'), FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function verifyMessage(MessageSending $event): void
    {
        if (!self::mailIsSafe() || ($event->data['mailer'] ?? null) !== config('mail.default')) {
            throw new RuntimeException('Posta non sicura per il test browser locale.');
        }

        $recipient = config('local_browser_test.mail_recipient');
        if (config('mail.default') === 'local_test' || $recipient) {
            $to = $event->message->getTo();
            if (count($to) !== 1 || strcasecmp($to[0]->getAddress(), $recipient) !== 0
                || $event->message->getCc() !== [] || $event->message->getBcc() !== []) {
                throw new RuntimeException('Destinatari non validi per il test browser locale.');
            }
        }
    }
}
