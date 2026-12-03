<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class AccountEmailValidation
{
    public static function run(Closure $callback, string $field = 'email'): mixed
    {
        try {
            return $callback();
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062
                && str_contains($exception->getSql(), 'account_email_registry')) {
                throw ValidationException::withMessages([$field => 'Questa email è già utilizzata da un altro account.']);
            }

            throw $exception;
        }
    }
}
