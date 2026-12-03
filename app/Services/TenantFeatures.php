<?php

namespace App\Services;

use App\Models\Tenant;
use LogicException;

class TenantFeatures
{
    public const LABELS = [
        'ddt_from_invoice' => 'DDT da fattura',
        'workorder' => 'Ordini di lavoro e portale operai',
        'assistance' => 'Assistenza',
        'accounting' => 'Contabilità',
        'fatturapa_send' => 'Invio FatturaPA',
        'third_party' => 'Lavorazioni conto terzi',
        'sales_agents' => 'Agenti',
        'agenda' => 'Agenda',
    ];

    public function enabled(string $feature, ?Tenant $tenant = null): bool
    {
        if (!array_key_exists($feature, self::LABELS)) {
            throw new LogicException('Modulo aziendale non riconosciuto.');
        }

        $settings = ($tenant ?? app(TenantContext::class)->current())->featureSettings;
        if ($settings === null) {
            throw new LogicException('Moduli aziendali non configurati.');
        }

        return $settings->getAttribute($feature);
    }

    public function values(array $enabled): array
    {
        $values = array_fill_keys(array_keys(self::LABELS), false);
        foreach ($enabled as $feature) {
            if (!array_key_exists($feature, $values)) {
                throw new LogicException('Modulo aziendale non riconosciuto.');
            }
            $values[$feature] = true;
        }

        return $values;
    }
}
