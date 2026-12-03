<?php

namespace App\Console\Concerns;

use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Closure;
use InvalidArgumentException;
use RuntimeException;

trait RunsForTenant
{
    private function runForTenant(string $feature, Closure $callback): int
    {
        $id = $this->option('tenant');
        if (!is_string($id) || !ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]) === false) {
            throw new InvalidArgumentException('Specificare un ID azienda valido con --tenant.');
        }

        $context = app(TenantContext::class);
        $run = function () use ($feature, $callback): int {
            if (!app(TenantFeatures::class)->enabled($feature)) {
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
