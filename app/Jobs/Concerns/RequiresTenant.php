<?php

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\RequireTenantContext;
use App\Services\TenantContext;
use App\Support\TenantTransitionLock;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

trait RequiresTenant
{
    public readonly int $tenantId;

    private function setTenantId(int $tenantId): void
    {
        if ($tenantId < 1) {
            throw new InvalidArgumentException('Il lavoro richiede un ID azienda valido.');
        }

        $this->tenantId = $tenantId;
    }

    public function middleware(): array
    {
        return [new RequireTenantContext($this->tenantId)];
    }

    private function assertTenantContext(): void
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();
        app(TenantContext::class)->assertTenant($this->tenantId);
    }

    private function withTenantLock(Closure $callback): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('I lavori FatturaPA richiedono MySQL.');
        }

        $name = 'fatturapa:'.substr(hash('sha256', $connection->getDatabaseName().'|'.$this->tenantId), 0, 54);
        $result = $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name]);
        if ($result === null || (int) $result->acquired !== 1) {
            throw new RuntimeException('Un lavoro FatturaPA aziendale è già in corso o il blocco non è disponibile.');
        }

        try {
            $callback();
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }
}
