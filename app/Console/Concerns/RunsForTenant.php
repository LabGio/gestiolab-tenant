<?php

namespace App\Console\Concerns;

use App\Models\Tenant;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use RuntimeException;

trait RunsForTenant
{
    private function runForTenant(?string $feature, Closure $callback): int
    {
        $id = $this->option('tenant');
        if (!is_string($id) || !ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]) === false) {
            throw new InvalidArgumentException('Specificare un ID azienda valido con --tenant.');
        }

        $context = app(TenantContext::class);
        $run = function () use ($context, $feature, $callback): int {
            $tenant = Tenant::query()->whereKey($context->current()->getKey())
                ->where('status', Tenant::STATUS_ACTIVE)->first();
            if (!$tenant) {
                throw new AuthorizationException('Azienda del comando inesistente o non attiva.');
            }
            if ($feature !== null && !app(TenantFeatures::class)->enabled($feature, $tenant)) {
                throw new RuntimeException('Modulo aziendale non abilitato: '.$feature);
            }

            return $callback();
        };
        if ($context->isResolved()) {
            $context->assertTenant((int) $id);
            return $run();
        }

        return $context->runForJob((int) $id, $run);
    }
}
