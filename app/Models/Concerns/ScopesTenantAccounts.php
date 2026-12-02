<?php

namespace App\Models\Concerns;

use App\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

trait ScopesTenantAccounts
{
    public function scopeForCurrentTenant(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('tenant_id'), $this->currentTenantId());
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)
            ->where($this->qualifyColumn('tenant_id'), $this->currentTenantId());
    }

    private function currentTenantId(): int
    {
        try {
            return (int) app(TenantContext::class)->current()->getKey();
        } catch (LogicException) {
            throw new AuthorizationException('Contesto aziendale obbligatorio.');
        }
    }
}
