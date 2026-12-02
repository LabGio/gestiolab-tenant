<?php

namespace App\Support;

use App\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\DatabasePresenceVerifier;
use LogicException;

class TenantPresenceVerifier extends DatabasePresenceVerifier
{
    private array $tenantColumns = [];

    protected function table($table)
    {
        $query = parent::table($table);

        // Account email uniqueness is global across each authentication guard.
        if (in_array($table, ['users', 'workers', 'agents'], true)) {
            return $query;
        }

        $connection = $this->db->connection($this->connection);
        $key = $connection->getName() . ':' . $table;
        $hasTenant = $this->tenantColumns[$key] ??= $connection->getSchemaBuilder()->hasColumn($table, 'tenant_id');

        if ($hasTenant) {
            try {
                $tenantId = app(TenantContext::class)->current()->getKey();
            } catch (LogicException) {
                throw new AuthorizationException('Contesto aziendale obbligatorio.');
            }

            $query->where($table . '.tenant_id', $tenantId);
        }

        return $query;
    }
}
