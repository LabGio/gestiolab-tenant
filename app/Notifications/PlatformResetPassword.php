<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;

class PlatformResetPassword extends ResetPassword
{
    protected function resetUrl($notifiable): string
    {
        return url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
            'broker' => 'platform',
        ], false));
    }
}
