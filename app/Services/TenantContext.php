<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use LogicException;

class TenantContext
{
    private ?Tenant $tenant = null;

    public function resolveForGuard(string $guard): Tenant
    {
        if ($this->tenant !== null) {
            $this->clear();
            throw new LogicException('Il contesto aziendale è già stato risolto.');
        }

        $model = match ($guard) {
            'web' => User::class,
            'worker' => Worker::class,
            'agent' => Agent::class,
            default => throw new AuthorizationException('Tipo di account non autorizzato.'),
        };

        $authenticated = Auth::guard($guard)->user();
        if (!$authenticated instanceof $model) {
            throw new AuthorizationException('Account non autenticato o non valido.');
        }

        $account = $model::query()->find($authenticated->getAuthIdentifier());
        if (!$account || !$account->tenant_id || !$account->is_active) {
            throw new AuthorizationException('Account non associato a un’azienda attiva.');
        }

        $tenant = Tenant::query()
            ->whereKey($account->tenant_id)
            ->where('status', Tenant::STATUS_ACTIVE)
            ->first();

        if (!$tenant) {
            throw new AuthorizationException('Azienda inesistente o non attiva.');
        }

        return $this->tenant = $tenant;
    }

    public function current(): Tenant
    {
        return $this->tenant ?? throw new LogicException('Contesto aziendale non disponibile.');
    }

    public function isResolved(): bool
    {
        return $this->tenant !== null;
    }

    public function assertTenant(int $tenantId): void
    {
        if ($this->current()->getKey() !== $tenantId) {
            throw new AuthorizationException('Azienda non autorizzata.');
        }
    }

    public function runForJob(int $tenantId, Closure $callback): mixed
    {
        if ($this->tenant !== null) {
            $this->clear();
            throw new LogicException('Il contesto aziendale è già stato risolto.');
        }

        $tenant = Tenant::query()
            ->whereKey($tenantId)
            ->where('status', Tenant::STATUS_ACTIVE)
            ->first();

        if (!$tenant) {
            throw new AuthorizationException('Azienda del job inesistente o non attiva.');
        }

        $this->tenant = $tenant;

        try {
            return $callback();
        } finally {
            $this->clear();
        }
    }

    public function clear(): void
    {
        $this->tenant = null;
    }
}
