<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class WorkerResetPassword extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $resetUrl = $this->resetUrl($notifiable);
        $expire = (int) config('auth.passwords.workers.expire');

        return (new MailMessage)
            ->subject('Benvenuto in GestioLab - imposta la tua password')
            ->greeting('Ciao ' . $notifiable->name . '!')
            ->line('È stato creato un account operaio per te su GestioLab.')
            ->line('Per completare l\'attivazione del profilo, imposta la tua password cliccando sul pulsante qui sotto.')
            ->action('Imposta password', $resetUrl)
            ->line("Questo link scadrà tra {$expire} minuti.")
            ->line('Se non ti aspettavi questa email, puoi ignorarla senza fare nulla.');
    }

    protected function resetUrl($notifiable): string
    {
        return url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
            'broker' => 'workers',
        ], false));
    }
}
