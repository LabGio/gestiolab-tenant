<?php

namespace App\Services;

use Illuminate\Auth\Passwords\PasswordBrokerManager;
use LogicException;

class AccountPasswordBrokerManager extends PasswordBrokerManager
{
    protected function createTokenRepository(array $config)
    {
        if (($config['driver'] ?? 'database') !== 'database') {
            throw new LogicException('Il recupero password degli account richiede il repository database.');
        }

        $key = $this->app['config']['app.key'];
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7));
        }

        return new AccountPasswordTokenRepository(
            $this->app['db']->connection($config['connection'] ?? null),
            $this->app['hash'],
            $config['table'],
            $key,
            ($config['expire'] ?? 60) * 60,
            $config['throttle'] ?? 0,
        );
    }
}
