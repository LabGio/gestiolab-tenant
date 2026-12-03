<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\TenantFatturapaSettings;
use Exception;

class CreditNoteFatturaPaXmlGenerator
{
    public function __construct(private CreditNote $creditNote)
    {
        app(TenantContext::class)->assertTenant((int) $creditNote->tenant_id);
        $this->creditNote = $creditNote->loadMissing('customer', 'items.product', 'invoice.items.serials');
    }

    /**
     * @return array{xml:string,filename:string}
     */
    public function generate(): array
    {
        $creditNote = $this->creditNote;
        $creditNote->assertDocumentIssued();
        $creditNote->invoice?->assertDocumentIssued();

        // helper: sanitize VAT (remove IT prefix and non-digits)
        $sanitizeVat = function ($vat) {
            if (!$vat) return null;
            $vat = trim((string) $vat);
            $vat = preg_replace('/^IT/i', '', $vat);
            $digits = preg_replace('/[^0-9]/', '', $vat);
            return $digits ?: null;
        };

        $company = CompanySetting::activeOrFirst();
        if (!$company) {
            throw new Exception('Configurazione aziendale non trovata');
        }

        $sellerVat = $sanitizeVat($company->vat_number);
        if (empty($sellerVat)) {
            throw new Exception('Partita IVA aziendale non valida per XML FatturaPA');
        }

        $sellerTaxCode = trim((string) ($company->tax_code ?? ''));
        $sellerTaxRegime = trim((string) ($company->tax_regime ?? '')) ?: 'RF01';
        $sellerAddress = $company->legalAddress() ?? $company->defaultAddress();
        $sellerAddressLine = $sellerAddress ? trim((string) ($sellerAddress->address ?? '')) : null;
        $sellerCap = $sellerAddress ? ($sellerAddress->postal_code ?? null) : null;
        $sellerCity = $sellerAddress ? ($sellerAddress->city ?? null) : null;
        $sellerProvince = $sellerAddress ? ($sellerAddress->province ?? null) : null;
        $sellerCountry = $sellerAddress ? ($sellerAddress->country ?? 'IT') : null;

        $settings = TenantFatturapaSettings::current();
        $customerPec = trim((string) (optional($creditNote->customer)->pec ?? ''));
        $customerSdiCode = trim((string) (optional($creditNote->customer)->sdi_code ?? ''));
        $codiceDestinatario = $customerSdiCode !== ''
            ? $customerSdiCode
            : ($customerPec !== '' ? '0000000' : (string) $settings->xml_codice_destinatario);

        $xmlVersione = $settings->xml_versione;
        $sistema = htmlspecialchars((string) $settings->xml_sistema_emittente, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $rootAttrs = $sistema
            ? ' versione="' . $xmlVersione . '" SistemaEmittente="' . $sistema . '"'
            : ' versione="' . $xmlVersione . '"';

        $rootXml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<FatturaElettronica' . $rootAttrs . ' xmlns="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" xmlns:ds="http://www.w3.org/2000/09/xmldsig#"></FatturaElettronica>';
        $xml = new \SimpleXMLElement($rootXml);

        // Header
        $header = $xml->addChild('FatturaElettronicaHeader');
        $header->addAttribute('xmlns', '');

        $datiTrasmissione = $header->addChild('DatiTrasmissione');
        $idTrasm = $datiTrasmissione->addChild('IdTrasmittente');
        $idTrasm->addChild('IdPaese', 'IT');
        $idTrasm->addChild('IdCodice', $sellerVat);
        $datiTrasmissione->addChild('ProgressivoInvio', (string) $settings->xml_progressivo_invio);
        $datiTrasmissione->addChild('FormatoTrasmissione', $xmlVersione);
        $datiTrasmissione->addChild('CodiceDestinatario', (string) $codiceDestinatario);
        if ($customerPec !== '' && $codiceDestinatario === '0000000') {
            $datiTrasmissione->addChild('PECDestinatario', $customerPec);
        }
        if ($company && $company->email) {
            $ct = $datiTrasmissione->addChild('ContattiTrasmittente');
            $ct->addChild('Email', (string) $company->email);
        }

        // CedentePrestatore
        $cedente = $header->addChild('CedentePrestatore');
        $datiAnagrafici = $cedente->addChild('DatiAnagrafici');
        $idFisc = $datiAnagrafici->addChild('IdFiscaleIVA');
        $idFisc->addChild('IdPaese', 'IT');
        $idFisc->addChild('IdCodice', $sellerVat);
        if ($sellerTaxCode !== '') {
            $datiAnagrafici->addChild('CodiceFiscale', $sellerTaxCode);
        }
        $anagrafica = $datiAnagrafici->addChild('Anagrafica');
        $anagrafica->addChild('Denominazione', (string) ($company->company_name ?? ''));
        $datiAnagrafici->addChild('RegimeFiscale', $sellerTaxRegime);
        $companyPhone = $this->normalizePhoneForXml($company->phone ?? null);

        if ($company && ($company->email || $companyPhone !== null)) {
            $cont = $cedente->addChild('Contatti');
            if ($company->email) {
                $cont->addChild('Email', (string) $company->email);
            }
            if ($companyPhone !== null) {
                $cont->addChild('Telefono', $companyPhone);
            }
        }
        $sede = $cedente->addChild('Sede');
        if (!empty($sellerAddressLine)) $sede->addChild('Indirizzo', $sellerAddressLine);
        if (!empty($sellerCap)) $sede->addChild('CAP', (string) $sellerCap);
        if (!empty($sellerCity)) $sede->addChild('Comune', (string) $sellerCity);
        if (!empty($sellerProvince)) $sede->addChild('Provincia', (string) $sellerProvince);
        if (!empty($sellerCountry)) $sede->addChild('Nazione', (string) $sellerCountry);
        if (!empty($company->rea_office) && !empty($company->rea_number)) {
            $rea = $cedente->addChild('IscrizioneREA');
            $rea->addChild('Ufficio', (string) $company->rea_office);
            $rea->addChild('NumeroREA', (string) $company->rea_number);
            if ($company->share_capital !== null) {
                $rea->addChild('CapitaleSociale', number_format((float) $company->share_capital, 2, '.', ''));
            }
            $rea->addChild('StatoLiquidazione', $company->in_liquidation ? 'LS' : 'LN');
        }

        // CessionarioCommittente
        $cessionario = $header->addChild('CessionarioCommittente');
        $datiAn = $cessionario->addChild('DatiAnagrafici');
        $customer = $creditNote->customer;
        $customerAddress = null;
        if ($customer) {
            $customerAddress = $customer->addresses()->where('is_default', true)->first() ?? $customer->addresses()->first();
        }
        $customerVat = $sanitizeVat(optional($customer)->vat_number ?? null);
        if ($customer && $customerVat) {
            $idF = $datiAn->addChild('IdFiscaleIVA');
            $idF->addChild('IdPaese', 'IT');
            $idF->addChild('IdCodice', $customerVat);
        }
        if ($customer && !empty($customer->tax_code)) {
            $datiAn->addChild('CodiceFiscale', (string) $customer->tax_code);
        }
        $an = $datiAn->addChild('Anagrafica');
        $an->addChild('Denominazione', (string) (optional($customer)->company_name ?? ''));
        $sedeC = $cessionario->addChild('Sede');
        $customerStreet = $customerAddress ? trim((string) (($customerAddress->street ?? '') . ' ' . ($customerAddress->street_number ?? ''))) : '';
        $customerCap = $customerAddress ? ($customerAddress->zip_code ?? $customerAddress->postal_code ?? '') : '';
        $customerCity = $customerAddress ? ($customerAddress->city ?? '') : '';
        $customerProvince = $customerAddress ? ($customerAddress->province ?? '') : '';
        $customerCountry = $customerAddress ? ($customerAddress->country_code ?? 'IT') : 'IT';
        if (!empty($customerStreet)) $sedeC->addChild('Indirizzo', $customerStreet);
        if (!empty($customerCap)) $sedeC->addChild('CAP', (string) $customerCap);
        if (!empty($customerCity)) $sedeC->addChild('Comune', (string) $customerCity);
        if (!empty($customerProvince)) $sedeC->addChild('Provincia', (string) $customerProvince);
        if (!empty($customerCountry)) $sedeC->addChild('Nazione', (string) $customerCountry);

        // Body
        $body = $xml->addChild('FatturaElettronicaBody');
        $body->addAttribute('xmlns', '');

        $datiGenerali = $body->addChild('DatiGenerali');
        $datiDoc = $datiGenerali->addChild('DatiGeneraliDocumento');
        $datiDoc->addChild('TipoDocumento', 'TD04');
        $datiDoc->addChild('Divisa', 'EUR');
        $datiDoc->addChild('Data', $creditNote->credit_note_date ? $creditNote->credit_note_date->format('Y-m-d') : now()->format('Y-m-d'));
        $datiDoc->addChild('Numero', $creditNote->credit_note_number);

        // Riferimento fattura collegata (se presente)
        if ($creditNote->invoice) {
            $col = $datiGenerali->addChild('DatiFattureCollegate');
            $col->addChild('IdDocumento', (string) $creditNote->invoice->invoice_number);
            if ($creditNote->invoice->invoice_date) {
                $col->addChild('Data', $creditNote->invoice->invoice_date->format('Y-m-d'));
            }
        }

        $datiBeni = $body->addChild('DatiBeniServizi');

        $ivaSummary = [];
        $sumImponibile = 0.0;
        $sumImposta = 0.0;
        $lineNumber = 1;

        // Nota di credito: importi negativi
        $sign = -1.0;

        foreach ($creditNote->items as $item) {
            $line = $datiBeni->addChild('DettaglioLinee');
            $line->addChild('NumeroLinea', (string) $lineNumber++);
            $line->addChild('Descrizione', (string) ($item->product_name ?? optional($item->product)->name ?? ''));
            $qta = is_numeric($item->quantity) ? (float) $item->quantity : 0.0;
            $line->addChild('Quantita', number_format($qta, 3, '.', ''));

            $unit = $sign * (is_numeric($item->price) ? (float) $item->price : 0.0);
            $tot = $sign * (is_numeric($item->subtotal) ? (float) $item->subtotal : 0.0);

            $line->addChild('PrezzoUnitario', number_format($unit, 2, '.', ''));
            $line->addChild('PrezzoTotale', number_format($tot, 2, '.', ''));

            $aliquota = $item->vat_rate ?? optional($item->product)->vat_rate ?? 22.0;
            $aliquotaFmt = number_format((float) $aliquota, 2, '.', '');
            $line->addChild('AliquotaIVA', $aliquotaFmt);
            if ((float) $aliquota == 0.0) {
                $line->addChild('Natura', $settings->xml_natura_zero);
            }

            foreach ($this->resolveSerialNumbersForItem($item) as $serialNumber) {
                $this->appendSerialData($line, $serialNumber);
            }

            $taxKey = $aliquotaFmt;
            $imponibile = $tot;
            $imposta = round($imponibile * ((float) $aliquota / 100), 2);
            $sumImponibile += $imponibile;
            $sumImposta += $imposta;

            if (!isset($ivaSummary[$taxKey])) {
                $ivaSummary[$taxKey] = ['imponibile' => 0.0, 'imposta' => 0.0];
            }
            $ivaSummary[$taxKey]['imponibile'] += $imponibile;
            $ivaSummary[$taxKey]['imposta'] += $imposta;
        }

        foreach ($ivaSummary as $aliquota => $vals) {
            $ri = $datiBeni->addChild('DatiRiepilogo');
            $ri->addChild('AliquotaIVA', (string) $aliquota);
            if ((float) $aliquota == 0.0) {
                $ri->addChild('Natura', $settings->xml_natura_zero);
            }
            $ri->addChild('ImponibileImporto', number_format($vals['imponibile'], 2, '.', ''));
            $ri->addChild('Imposta', number_format($vals['imposta'], 2, '.', ''));
        }

        $calculatedTotal = round($sumImponibile + $sumImposta, 2);
        $datiDoc->addChild('ImportoTotaleDocumento', number_format($calculatedTotal, 2, '.', ''));

        $xmlString = $this->normalizeCurrencyReferencesInXml((string) $xml->asXML());

        $vat = (string) ($company->vat_number ?? 'IT00000000000');
        $vat = preg_replace('/^IT/i', '', $vat);
        $vat = preg_replace('/[^0-9]/', '', $vat) ?: '00000000000';
        $cnNumber = str_replace('-', '', (string) ($creditNote->credit_note_number ?? $creditNote->id));
        $fileName = sprintf('IT%s_%s.xml', $vat, $cnNumber);

        return ['xml' => $xmlString, 'filename' => $fileName];
    }

    /**
     * @return array<int, string>
     */
    private function resolveSerialNumbersForItem($creditNoteItem): array
    {
        $invoice = $this->creditNote->invoice;
        if (!$invoice || !$invoice->relationLoaded('items')) {
            return [];
        }

        $sameProductItems = $invoice->items->filter(function ($invoiceItem) use ($creditNoteItem) {
            return (int) ($invoiceItem->product_id ?? 0) === (int) ($creditNoteItem->product_id ?? 0);
        });

        if ($sameProductItems->isEmpty()) {
            return [];
        }

        $matchedItems = $sameProductItems->filter(function ($invoiceItem) use ($creditNoteItem) {
            if (round((float) ($invoiceItem->price ?? 0), 2) !== round((float) ($creditNoteItem->price ?? 0), 2)) {
                return false;
            }

            if (!empty($creditNoteItem->sku) && !empty($invoiceItem->sku) && trim((string) $creditNoteItem->sku) !== trim((string) $invoiceItem->sku)) {
                return false;
            }

            if (!empty($creditNoteItem->barcode) && !empty($invoiceItem->barcode) && trim((string) $creditNoteItem->barcode) !== trim((string) $invoiceItem->barcode)) {
                return false;
            }

            if (!empty($creditNoteItem->nameproduct) && !empty($invoiceItem->nameproduct) && trim((string) $creditNoteItem->nameproduct) !== trim((string) $invoiceItem->nameproduct)) {
                return false;
            }

            return true;
        });

        $sourceItems = $matchedItems->isNotEmpty() ? $matchedItems : $sameProductItems;

        $serialNumbers = $sourceItems
            ->flatMap(fn ($invoiceItem) => $invoiceItem->serials->pluck('serial_number'))
            ->filter(fn ($serialNumber) => filled($serialNumber))
            ->map(fn ($serialNumber) => trim((string) $serialNumber))
            ->unique()
            ->values();

        $limit = $this->resolveSerialLimit($creditNoteItem->quantity ?? null);
        if ($limit !== null) {
            $serialNumbers = $serialNumbers->take($limit);
        }

        return $serialNumbers->all();
    }

    private function resolveSerialLimit($quantity): ?int
    {
        if (!is_numeric($quantity)) {
            return null;
        }

        $numericQuantity = (float) $quantity;
        if ($numericQuantity <= 0) {
            return 0;
        }

        $roundedQuantity = (int) round($numericQuantity);

        return abs($numericQuantity - $roundedQuantity) < 0.0001
            ? $roundedQuantity
            : null;
    }

    private function appendSerialData(\SimpleXMLElement $line, string $serialNumber): void
    {
        $serialNumber = trim($serialNumber);
        if ($serialNumber === '') {
            return;
        }

        $extraData = $line->addChild('AltriDatiGestionali');
        $extraData->addChild('TipoDato', 'SERIALE');
        $extraData->addChild('RiferimentoTesto', $serialNumber);
    }

    private function normalizeCurrencyReferencesInXml(string $xml): string
    {
        $xml = str_replace('€', 'EUR', $xml);

        return (string) preg_replace('/\beuro\b/iu', 'EUR', $xml);
    }

    private function normalizePhoneForXml(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        $normalized = preg_replace('/\D+/', '', $phone) ?? '';
        if ($normalized === '') {
            return null;
        }

        if (strlen($normalized) < 5) {
            return null;
        }

        return substr($normalized, 0, 12);
    }
}
