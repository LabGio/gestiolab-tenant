<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\TenantFatturapaSettings;

class FatturaXmlPreflightService
{
    public function validateInvoice(Invoice $invoice, ?CompanySetting $company = null): array
    {
        app(TenantContext::class)->assertTenant((int) $invoice->tenant_id);
        $invoice->loadMissing([
            'customer',
            'customer.addresses',
            'items.nature',
            'items.product',
            'items.product.nature',
            'advanceInvoices',
        ]);

        $company ??= CompanySetting::activeOrFirst();
        if ($company) {
            app(TenantContext::class)->assertTenant((int) $company->tenant_id);
        }

        $errors = [];
        $this->validateCompany($company, $errors);

        if (empty($invoice->invoice_number)) {
            $errors[] = 'Numero fattura mancante.';
        }
        foreach ($invoice->advanceInvoices as $advanceInvoice) {
            if (empty($advanceInvoice->invoice_number)) {
                $errors[] = 'Una fattura di acconto collegata è ancora in bozza.';
            }
        }
        if (empty($invoice->invoice_date)) {
            $errors[] = 'Data fattura mancante.';
        }

        $customer = $invoice->customer;
        if (!$customer) {
            $errors[] = 'Cliente non assegnato alla fattura.';
        } else {
            $this->validateSubjectIdentity($customer, 'Cliente', $errors);
            $this->validateSubjectAddress($customer, 'Cliente', $errors);
            $this->validateRecipientDestination($customer, $errors);
        }

        if ($invoice->items->isEmpty()) {
            $errors[] = 'La fattura non contiene righe (items).';
        } else {
            $requiresIntentDeclarationData = false;

            foreach ($invoice->items as $i => $item) {
                $idx = $i + 1;
                $description = trim((string) ($item->nameproduct ?? optional($item->product)->name ?? ''));
                if ($description === '') {
                    $errors[] = "Riga {$idx}: descrizione mancante.";
                }
                if (!is_numeric($item->quantity)) {
                    $errors[] = "Riga {$idx}: quantità non numerica.";
                }
                if (!is_numeric($item->price)) {
                    $errors[] = "Riga {$idx}: prezzo non numerico.";
                }
                if (!is_numeric($item->subtotal)) {
                    $errors[] = "Riga {$idx}: subtotale non numerico.";
                }

                $aliquota = $item->vat_rate ?? optional($item->product)->vat_rate ?? null;
                if ($aliquota === null || $aliquota === '') {
                    $errors[] = "Riga {$idx}: aliquota IVA mancante.";
                    continue;
                }

                $natureCode = $this->normalizeNatureCode(
                    $item->nature->nome
                        ?? optional(optional($item->product)->nature)->nome
                        ?? TenantFatturapaSettings::current()->xml_natura_zero
                );

                if ((float) $aliquota === 0.0 && $natureCode === '') {
                    $errors[] = "Riga {$idx}: natura IVA mancante per aliquota 0%.";
                }

                if ((float) $aliquota === 0.0 && $natureCode === 'N3.5') {
                    $requiresIntentDeclarationData = true;
                }
            }

            if ($requiresIntentDeclarationData && $customer) {
                $protocollo = trim((string) ($customer->dichiarazione_intento_protocollo ?? ''));
                if ($protocollo === '') {
                    $errors[] = 'Per le righe con Natura N3.5 il cliente deve avere il protocollo della dichiarazione d\'intento.';
                }

                if (empty($customer->dichiarazione_intento_data)) {
                    $errors[] = 'Per le righe con Natura N3.5 il cliente deve avere la data della dichiarazione d\'intento.';
                }
            }
        }

        return array_values(array_unique($errors));
    }

    public function validateCreditNote(CreditNote $creditNote, ?CompanySetting $company = null): array
    {
        app(TenantContext::class)->assertTenant((int) $creditNote->tenant_id);
        $creditNote->loadMissing([
            'customer',
            'customer.addresses',
            'items.product',
            'invoice',
        ]);

        $company ??= CompanySetting::activeOrFirst();
        if ($company) {
            app(TenantContext::class)->assertTenant((int) $company->tenant_id);
        }

        $errors = [];
        $this->validateCompany($company, $errors);

        if (empty($creditNote->credit_note_number)) {
            $errors[] = 'Numero nota di credito mancante.';
        }
        if ($creditNote->invoice && empty($creditNote->invoice->invoice_number)) {
            $errors[] = 'La fattura collegata alla nota di credito è ancora in bozza.';
        }
        if (empty($creditNote->credit_note_date)) {
            $errors[] = 'Data nota di credito mancante.';
        }

        $customer = $creditNote->customer;
        if (!$customer) {
            $errors[] = 'Cliente non assegnato alla nota di credito.';
        } else {
            $this->validateSubjectIdentity($customer, 'Cliente', $errors);
            $this->validateSubjectAddress($customer, 'Cliente', $errors);
            $this->validateRecipientDestination($customer, $errors);
        }

        if ($creditNote->items->isEmpty()) {
            $errors[] = 'La nota di credito non contiene righe (items).';
        } else {
            foreach ($creditNote->items as $i => $item) {
                $idx = $i + 1;
                $description = trim((string) ($item->product_name ?? optional($item->product)->name ?? ''));
                if ($description === '') {
                    $errors[] = "Riga {$idx}: descrizione mancante.";
                }
                if (!is_numeric($item->quantity)) {
                    $errors[] = "Riga {$idx}: quantità non numerica.";
                }
                if (!is_numeric($item->price)) {
                    $errors[] = "Riga {$idx}: prezzo non numerico.";
                }
                if (!is_numeric($item->subtotal)) {
                    $errors[] = "Riga {$idx}: subtotale non numerico.";
                }
                $aliquota = $item->vat_rate ?? optional($item->product)->vat_rate ?? null;
                if ($aliquota === null || $aliquota === '') {
                    $errors[] = "Riga {$idx}: aliquota IVA mancante.";
                }
            }
        }

        return array_values(array_unique($errors));
    }

    private function validateCompany(?CompanySetting $company, array &$errors): void
    {
        if (!$company) {
            $errors[] = 'Configurazione aziendale mancante.';
            return;
        }

        $sellerVat = $this->sanitizeVat($company->vat_number ?? null);
        $sellerAddress = $company->legalAddress() ?? $company->defaultAddress();

        if (trim((string) ($company->company_name ?? '')) === '') {
            $errors[] = 'Azienda: ragione sociale mancante.';
        }
        if ($sellerVat === null) {
            $errors[] = 'Azienda: partita IVA mancante o non valida.';
        }
        if (trim((string) ($company->tax_regime ?? '')) === '') {
            $errors[] = 'Azienda: regime fiscale mancante.';
        }
        if (!$sellerAddress) {
            $errors[] = 'Azienda: sede legale mancante.';
            return;
        }

        if (trim((string) ($sellerAddress->address ?? '')) === '') {
            $errors[] = 'Azienda: indirizzo sede legale mancante.';
        }
        if (trim((string) ($sellerAddress->postal_code ?? '')) === '') {
            $errors[] = 'Azienda: CAP sede legale mancante.';
        }
        if (trim((string) ($sellerAddress->city ?? '')) === '') {
            $errors[] = 'Azienda: comune sede legale mancante.';
        }

        $country = strtoupper(trim((string) ($sellerAddress->country ?? 'IT')));
        if ($country === '') {
            $errors[] = 'Azienda: nazione sede legale mancante.';
        }
        if ($country === 'IT' && trim((string) ($sellerAddress->province ?? '')) === '') {
            $errors[] = 'Azienda: provincia sede legale mancante.';
        }
    }

    private function validateSubjectIdentity($subject, string $label, array &$errors): void
    {
        if (trim((string) ($subject->company_name ?? '')) === '') {
            $errors[] = $label . ': ragione sociale/denominazione mancante.';
        }

        $vat = $this->sanitizeVat($subject->vat_number ?? null);
        $taxCode = trim((string) ($subject->tax_code ?? ''));

        if ($vat !== null) {
            if (!preg_match('/^[0-9]{11}$/', $vat)) {
                $errors[] = $label . ': partita IVA non valida (deve essere 11 cifre).';
            }
        } elseif ($taxCode !== '') {
            if (!preg_match('/^[A-Za-z0-9]{11,16}$/', $taxCode)) {
                $errors[] = $label . ': codice fiscale non valido.';
            }
        } else {
            $errors[] = $label . ': partita IVA o codice fiscale mancanti.';
        }
    }

    private function validateSubjectAddress($subject, string $label, array &$errors): void
    {
        $addresses = $subject->relationLoaded('addresses')
            ? $subject->addresses
            : $subject->addresses()->get();

        $address = $addresses->firstWhere('is_default', true) ?? $addresses->first();

        if (!$address) {
            $errors[] = $label . ': indirizzo mancante.';
            return;
        }

        $street = trim((string) (($address->street ?? '') . ' ' . ($address->street_number ?? '')));
        $zip = trim((string) ($address->zip_code ?? $address->postal_code ?? ''));
        $city = trim((string) ($address->city ?? ''));
        $country = strtoupper(trim((string) ($address->country_code ?? $address->country ?? 'IT')));
        $province = trim((string) ($address->province ?? ''));

        if ($street === '') {
            $errors[] = $label . ': indirizzo mancante.';
        }
        if ($zip === '') {
            $errors[] = $label . ': CAP mancante.';
        }
        if ($city === '') {
            $errors[] = $label . ': comune mancante.';
        }
        if ($country === '') {
            $errors[] = $label . ': nazione mancante.';
        }
        if ($country === 'IT' && $province === '') {
            $errors[] = $label . ': provincia mancante.';
        }
    }

    private function validateRecipientDestination($subject, array &$errors): void
    {
        $pec = trim((string) ($subject->pec ?? ''));
        $sdiCode = strtoupper(trim((string) ($subject->sdi_code ?? '')));
        $codDest = $sdiCode !== ''
            ? $sdiCode
            : ($pec !== '' ? '0000000' : (string) TenantFatturapaSettings::current()->xml_codice_destinatario);

        if ($codDest === '') {
            $errors[] = 'Cliente: codice destinatario mancante.';
        } elseif (!preg_match('/^[A-Z0-9]{7}$/', $codDest) && $codDest !== '0000000') {
            $errors[] = 'Cliente: codice destinatario non valido.';
        }

        if ($pec !== '' && !filter_var($pec, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Cliente: PEC destinatario non valida.';
        }
    }

    private function sanitizeVat($vat): ?string
    {
        if (!$vat) {
            return null;
        }

        $vat = trim((string) $vat);
        $vat = preg_replace('/^IT/i', '', $vat);
        $digits = preg_replace('/[^0-9]/', '', $vat);

        return $digits ?: null;
    }

    private function normalizeNatureCode($natureCode): string
    {
        $normalizedNatureCode = strtoupper(trim((string) $natureCode));
        if ($normalizedNatureCode !== '' && !str_starts_with($normalizedNatureCode, 'N')) {
            $normalizedNatureCode = 'N' . $normalizedNatureCode;
        }

        return $normalizedNatureCode;
    }
}
