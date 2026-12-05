<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\CompanyAddress;
use App\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

class CompanyService
{
    /**
     * Get the active company settings.
     * Results are cached for better performance.
     */
    public function getActiveCompany(): ?CompanySetting
    {
        $tenantId = app(TenantContext::class)->current()->getKey();
        $cacheKey = "active_company_settings:tenant:$tenantId";

        return Cache::remember($cacheKey, 3600, function () use ($tenantId) {
            return CompanySetting::with('addresses')
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->first();
        });
    }

    /**
     * Get the default address for the active company.
     */
    public function getDefaultAddress(): ?CompanyAddress
    {
        $company = $this->getActiveCompany();
        return $company?->defaultAddress();
    }

    /**
     * Get the legal address for the active company.
     */
    public function getLegalAddress(): ?CompanyAddress
    {
        $company = $this->getActiveCompany();
        return $company?->legalAddress();
    }

    /**
     * Get all addresses for the active company.
     */
    public function getAllAddresses()
    {
        $company = $this->getActiveCompany();
        return $company?->addresses()->where('is_active', true)->get() ?? collect();
    }

    /**
     * Get addresses by type.
     */
    public function getAddressesByType(string $type)
    {
        $company = $this->getActiveCompany();
        return $company?->addressesByType($type) ?? collect();
    }

    /**
     * Get company data formatted for PDF headers.
     */
    public function getCompanyDataForPdf(): array
    {
        $company = $this->getActiveCompany();

        if (!$company) {
            return [];
        }

        $legalAddress = $company->legalAddress();

        return [
            'name' => $company->full_name,
            'address' => $legalAddress?->full_address ?? '',
            'phone' => $company->phone,
            'email' => $company->email,
            'website' => $company->website,
            'vat_number' => $company->vat_number,
            'tax_code' => $company->tax_code,
            'tax_info' => $company->tax_info,
            'rea_info' => $company->rea_info,
            'share_capital' => $company->share_capital,
            'share_capital_status' => $company->share_capital_status,
            'legal_form' => $company->legal_form,
            'in_liquidation' => $company->in_liquidation,
            'bank_name' => $company->bank_name,
            'iban' => $company->iban,
            'swift_bic' => $company->swift_bic,
            'invoice_footer' => $company->invoice_footer,
            'logo_path' => $company->logo_path,
        ];
    }

    /**
     * Get company data formatted for electronic invoicing (FatturaPA).
     */
    public function getCompanyDataForElectronicInvoice(): array
    {
        $company = $this->getActiveCompany();

        if (!$company) {
            return [];
        }

        $legalAddress = $company->legalAddress();

        return [
            // Dati anagrafici cedente/prestatore
            'denominazione' => $company->company_name,
            'nome' => null,
            'cognome' => null,

            // Sede
            'indirizzo' => $legalAddress?->address ?? '',
            'numero_civico' => '', // Estrarre se necessario
            'cap' => $legalAddress?->postal_code ?? '',
            'comune' => $legalAddress?->city ?? '',
            'provincia' => $legalAddress?->province ?? '',
            'nazione' => $legalAddress?->country ?? 'IT',

            // Dati fiscali
            'id_fiscale_iva' => [
                'id_paese' => 'IT',
                'id_codice' => str_replace('IT', '', $company->vat_number ?? ''),
            ],
            'codice_fiscale' => $company->tax_code,
            'regime_fiscale' => $company->tax_regime ?? 'RF01',

            // Contatti
            'telefono' => $company->phone,
            'email' => $company->email,

            // Dati REA
            'iscrizione_rea' => [
                'ufficio' => $company->rea_office,
                'numero_rea' => $company->rea_number,
                'capitale_sociale' => $company->share_capital,
                'socio_unico' => null, // Da aggiungere se necessario
                'stato_liquidazione' => $company->in_liquidation ? 'LS' : 'LN',
            ],

            // Contatti trasmissione
            'codice_destinatario' => $company->sdi_code,
            'pec_destinatario' => $company->pec,
        ];
    }

    /**
     * Get invoice footer text.
     */
    public function getInvoiceFooter(): ?string
    {
        $company = $this->getActiveCompany();
        return $company?->invoice_footer;
    }

    /**
     * Get quote footer text.
     */
    public function getQuoteFooter(): ?string
    {
        $company = $this->getActiveCompany();
        return $company?->quote_footer;
    }

    /**
     * Get payment terms.
     */
    public function getPaymentTerms(): ?string
    {
        $company = $this->getActiveCompany();
        return $company?->payment_terms;
    }

    /**
     * Clear the company cache.
     */
    public function clearCache(): void
    {
        $tenantId = app(TenantContext::class)->current()->getKey();
        Cache::forget("active_company_settings:tenant:$tenantId");
    }

    /**
     * Update company settings and clear cache.
     */
    public function updateCompanySettings(array $data): ?CompanySetting
    {
        $company = $this->getActiveCompany();

        if ($company) {
            if (!$company->update($data)) {
                throw new \RuntimeException('Impossibile salvare le impostazioni aziendali.');
            }
            $this->clearCache();
        }

        return $company;
    }

    /**
     * Create or update a company address.
     */
    public function saveAddress(array $data, ?int $addressId = null): CompanyAddress
    {
        $company = $this->getActiveCompany();

        if (!$company) {
            throw new \Exception('No active company settings found');
        }

        if ($addressId) {
            $address = CompanyAddress::query()
                ->where('tenant_id', $company->tenant_id)
                ->where('company_setting_id', $company->id)
                ->findOrFail($addressId);
            $address->update($data);
        } else {
            $data['tenant_id'] = $company->tenant_id;
            $data['company_setting_id'] = $company->id;
            $address = CompanyAddress::create($data);
        }

        if ($data['is_default'] ?? false) {
            $address->setAsDefault();
        }

        $this->clearCache();

        return $address;
    }

    /**
     * Delete a company address.
     */
    public function deleteAddress(int $addressId): bool
    {
        $tenantId = app(TenantContext::class)->current()->getKey();
        $address = CompanyAddress::query()
            ->where('tenant_id', $tenantId)
            ->findOrFail($addressId);

        // Non permettere la cancellazione dell'indirizzo di default se è l'unico
        if ($address->is_default) {
            $company = $address->companySetting;
            $otherAddresses = $company->addresses()->where('id', '!=', $addressId)->count();

            if ($otherAddresses > 0) {
                // Imposta un altro indirizzo come default
                $newDefault = $company->addresses()
                    ->where('id', '!=', $addressId)
                    ->first();
                $newDefault->setAsDefault();
            }
        }

        $result = $address->delete();
        $this->clearCache();

        return $result;
    }
}
