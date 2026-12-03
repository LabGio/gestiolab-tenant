<?php

namespace App\Services;

use App\Models\TenantMailDelivery;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ReliableTenantMail
{
    public function send(string $kind, int $subjectId, string $recipient, Closure $send, bool $perRecipient = false): void
    {
        if (DB::connection()->transactionLevel() !== 0) {
            throw new RuntimeException('L’invio email non può essere eseguito dentro una transazione.');
        }
        $tenantId = app(TenantContext::class)->current()->getKey();
        $identity = hash('sha256', implode('|', [
            $tenantId, $kind, $subjectId, $perRecipient ? mb_strtolower(trim($recipient)) : '',
        ]));

        $this->withLock($identity, function () use ($identity, $tenantId, $kind, $subjectId, $recipient, $send): void {
            $delivery = TenantMailDelivery::query()->where('identity', $identity)->first();
            if ($delivery && $delivery->status === 'sent') {
                return;
            }
            if ($delivery && in_array($delivery->status, ['sending', 'uncertain'], true)) {
                throw new MailDeliveryStateException('Esito email incerto: verifica della piattaforma necessaria.');
            }
            if ($delivery && $delivery->status !== 'retry_authorized') {
                throw new RuntimeException('Stato invio email non riconosciuto.');
            }

            if ($delivery) {
                if (mb_strtolower(trim($delivery->recipient)) !== mb_strtolower(trim($recipient))) {
                    $delivery->update(['status' => 'uncertain', 'pending_recipient' => $recipient]);
                    throw new MailDeliveryStateException('Destinatario modificato: è necessaria una nuova verifica.');
                }
                $delivery->update(['status' => 'sending']);
            } else {
                $delivery = TenantMailDelivery::create([
                    'tenant_id' => $tenantId, 'kind' => $kind, 'subject_id' => $subjectId,
                    'identity' => $identity, 'recipient' => $recipient, 'status' => 'sending',
                ]);
            }

            try {
                if ($send() === null) {
                    throw new RuntimeException('Invio email non confermato.');
                }
                if (DB::connection()->transactionLevel() !== 0) {
                    throw new RuntimeException('Transazione aperta durante l’invio email.');
                }
            } catch (Throwable $exception) {
                $delivery->update(['status' => 'uncertain']);
                throw $exception;
            }

            $delivery->update(['status' => 'sent', 'sent_at' => now()]);
        });
    }

    public function resolve(TenantMailDelivery $delivery, string $resolution): void
    {
        if (!in_array($resolution, ['sent', 'retry_authorized'], true)) {
            throw new \InvalidArgumentException('Risoluzione non valida.');
        }

        $this->withLock($delivery->identity, function () use ($delivery, $resolution): void {
            $delivery->refresh();
            if (!in_array($delivery->status, ['sending', 'uncertain'], true)) {
                throw new MailDeliveryStateException('L’esito email non richiede più una verifica.');
            }
            $delivery->update([
                'status' => $resolution,
                'sent_at' => $resolution === 'sent' ? now() : null,
                'recipient' => $resolution === 'retry_authorized'
                    ? ($delivery->pending_recipient ?? $delivery->recipient)
                    : $delivery->recipient,
                'pending_recipient' => null,
            ]);
            Log::info('Esito email verificato dalla piattaforma', [
                'delivery_id' => $delivery->id,
                'tenant_id' => $delivery->tenant_id,
                'resolution' => $resolution,
                'platform_account_id' => auth('platform')->id(),
            ]);
        });
    }

    private function withLock(string $identity, Closure $callback): mixed
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('Gli invii affidabili richiedono un database MySQL.');
        }
        $name = 'mail:'.substr(hash('sha256', $connection->getDatabaseName().'|'.$identity), 0, 59);
        $result = $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name]);
        if ($result === null || $result->acquired === null) {
            throw new RuntimeException('Impossibile acquisire il blocco per l’invio email.');
        }
        if ((int) $result->acquired !== 1) {
            throw new MailDeliveryStateException('Invio email già in corso.');
        }

        try {
            return $callback();
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }
}
