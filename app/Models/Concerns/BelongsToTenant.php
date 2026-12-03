<?php

namespace App\Models\Concerns;

use App\Models\Subject;
use App\Models\Tenant;
use App\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function ($builder): void {
            try {
                $tenantId = app(TenantContext::class)->current()->getKey();
            } catch (LogicException) {
                throw new AuthorizationException('Contesto aziendale obbligatorio.');
            }

            $builder->where($builder->getModel()->qualifyColumn('tenant_id'), $tenantId);
        });
    }

    public function save(array $options = [])
    {
        $this->validateTenantOwnership(!$this->exists);

        return parent::save($options);
    }

    public function delete()
    {
        if ($this->exists) {
            $this->assertTenantOwnership(false);
        }

        return parent::delete();
    }

    protected function incrementOrDecrement($column, $amount, $extra, $method)
    {
        if ($this->exists) {
            if ($column === 'tenant_id' || str_ends_with($column, '_id')) {
                throw new LogicException('Non è consentito incrementare identificativi aziendali.');
            }

            $this->forceFill($extra);
            $this->validateTenantOwnership(false);
        }

        return parent::incrementOrDecrement($column, $amount, $extra, $method);
    }

    private function validateTenantOwnership(bool $creating): void
    {
        $tenantId = $this->assertTenantOwnership($creating);

        if ($creating) {
            $this->tenant_id = $tenantId;
        }

        $relations = [
            'customer_id' => Subject::class,
            'category_id' => \App\Models\ProductCategory::class,
            'product_id' => \App\Models\Product::class,
            'order_id' => \App\Models\Order::class,
            'quote_id' => \App\Models\Quote::class,
            'ddt_id' => \App\Models\Ddt::class,
            'invoice_id' => \App\Models\Invoice::class,
            'credit_note_id' => \App\Models\CreditNote::class,
            'piano_dei_conti_id' => \App\Models\PianoDeiConti::class,
            'company_setting_id' => \App\Models\CompanySetting::class,
            'prima_nota_id' => \App\Models\PrimaNota::class,
            'conto_id' => \App\Models\Conto::class,
            'conto_iva_debito_id' => \App\Models\Conto::class,
            'conto_iva_credito_id' => \App\Models\Conto::class,
            'conto_vendite_id' => \App\Models\Conto::class,
            'conto_acquisti_id' => \App\Models\Conto::class,
            'conto_indetraibile_id' => \App\Models\Conto::class,
            'codice_iva_id' => \App\Models\CodiceIva::class,
            'default_codice_iva_id' => \App\Models\CodiceIva::class,
            'scadenza_id' => \App\Models\Scadenza::class,
            'pagamento_id' => \App\Models\Pagamento::class,
            'work_order_id' => \App\Models\WorkOrder::class,
            'ticket_id' => \App\Models\Ticket::class,
            'sales_case_id' => \App\Models\SalesCase::class,
            'agenda_item_id' => \App\Models\AgendaItem::class,
            'received_invoice_id' => \App\Models\ReceivedInvoice::class,
            'supplier_id' => \App\Models\Supplier::class,
            'inbound_ddt_id' => \App\Models\InboundDdt::class,
            'advance_invoice_id' => \App\Models\Invoice::class,
            'final_invoice_id' => \App\Models\Invoice::class,
            'team_id' => \App\Models\WorkTeam::class,
            'created_by' => \App\Models\User::class,
        ];

        foreach ($relations as $attribute => $modelClass) {
            if ($this->{$attribute} !== null && ($creating || $this->isDirty($attribute))) {
                $parent = $modelClass::withoutGlobalScopes()->find($this->{$attribute});
                if (!$parent || (int) $parent->tenant_id !== (int) $tenantId) {
                    throw new AuthorizationException('Il record associato appartiene ad un altro tenant.');
                }
            }
        }
    }

    private function assertTenantOwnership(bool $creating): int
    {
        try {
            $tenantId = (int) app(TenantContext::class)->current()->getKey();
        } catch (LogicException) {
            throw new AuthorizationException('Contesto aziendale obbligatorio.');
        }

        if (($this->tenant_id !== null && (int) $this->tenant_id !== (int) $tenantId)
            || (!$creating && (int) $this->getRawOriginal('tenant_id') !== (int) $tenantId)) {
            throw new AuthorizationException('Record appartenente ad un altro tenant.');
        }

        if (!$creating && $this->tenant_id === null) {
            throw new AuthorizationException('Impossibile rimuovere il tenant dal record.');
        }

        return $tenantId;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
