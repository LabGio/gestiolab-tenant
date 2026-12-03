<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\TenantFatturapaSettings;
use Exception;

class FatturaXmlGenerator
{
    private Invoice $invoice;
    private CompanySetting $company;

    public function __construct(Invoice $invoice)
    {
        app(TenantContext::class)->assertTenant((int) $invoice->tenant_id);
        $this->invoice = $invoice->loadMissing([
            'customer',
            'customer.addresses',
            'items.nature',
            'items.serials',
            'items.product',
            'items.product.nature',
            'advanceInvoices',
        ]);

        $this->company = CompanySetting::activeOrFirst()
            ?? throw new Exception('Configurazione aziendale non trovata');
    }

    public function generate(): string
    {
        $this->invoice->assertDocumentIssued();
        foreach ($this->invoice->advanceInvoices as $advanceInvoice) {
            $advanceInvoice->assertDocumentIssued();
        }
        $settings = TenantFatturapaSettings::current();
        $xmlVersione = (string) $settings->xml_versione;
        $sistema = htmlspecialchars((string) $settings->xml_sistema_emittente, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $rootAttrs = $sistema !== ''
            ? ' versione="' . $xmlVersione . '" SistemaEmittente="' . $sistema . '"'
            : ' versione="' . $xmlVersione . '"';

        $rootXml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<FatturaElettronica' . $rootAttrs . ' xmlns="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" xmlns:ds="http://www.w3.org/2000/09/xmldsig#"></FatturaElettronica>';

        $xml = new \SimpleXMLElement($rootXml);

        $sanitizeVat = function ($vat): ?string {
            if (!$vat) {
                return null;
            }
            $vat = trim((string) $vat);
            $vat = preg_replace('/^IT/i', '', $vat);
            $digits = preg_replace('/[^0-9]/', '', $vat);
            return $digits ?: null;
        };

        $sellerVat = $sanitizeVat($this->company->vat_number);
        if (empty($sellerVat)) {
            throw new Exception('Partita IVA aziendale non valida per XML FatturaPA');
        }

        $sellerTaxCode = trim((string) ($this->company->tax_code ?? ''));
        $sellerTaxRegime = trim((string) ($this->company->tax_regime ?? '')) ?: 'RF01';

        $sellerAddress = $this->company->legalAddress() ?? $this->company->defaultAddress();
        if (!$sellerAddress) {
            throw new Exception('Sede legale aziendale mancante per XML FatturaPA');
        }

        $customer = $this->invoice->customer;
        if (!$customer) {
            throw new Exception('Cliente mancante in fattura');
        }

        $customerAddress = $customer->addresses->firstWhere('is_default', true)
            ?? $customer->addresses->first();

        $customerPec = trim((string) (optional($customer)->pec ?? ''));
        $customerSdiCode = trim((string) (optional($customer)->sdi_code ?? ''));
        $codiceDestinatario = $customerSdiCode !== ''
            ? $customerSdiCode
            : ($customerPec !== '' ? '0000000' : (string) $settings->xml_codice_destinatario);

        $progressivoInvio = $this->getProgressivoInvio();

        $header = $xml->addChild('FatturaElettronicaHeader');
        $header->addAttribute('xmlns', '');

        $datiTrasmissione = $header->addChild('DatiTrasmissione');
        $idTrasm = $datiTrasmissione->addChild('IdTrasmittente');
        $idTrasm->addChild('IdPaese', 'IT');
        $idTrasm->addChild('IdCodice', $sellerVat);
        $datiTrasmissione->addChild('ProgressivoInvio', $progressivoInvio);
        $datiTrasmissione->addChild('FormatoTrasmissione', $xmlVersione);
        $datiTrasmissione->addChild('CodiceDestinatario', $codiceDestinatario);
        if ($customerPec !== '' && $codiceDestinatario === '0000000') {
            $datiTrasmissione->addChild('PECDestinatario', $customerPec);
        }

        if (!empty($this->company->email)) {
            $ct = $datiTrasmissione->addChild('ContattiTrasmittente');
            $ct->addChild('Email', (string) $this->company->email);
        }

        $cedente = $header->addChild('CedentePrestatore');
        $datiAnagrafici = $cedente->addChild('DatiAnagrafici');
        $idFisc = $datiAnagrafici->addChild('IdFiscaleIVA');
        $idFisc->addChild('IdPaese', 'IT');
        $idFisc->addChild('IdCodice', $sellerVat);
        if ($sellerTaxCode !== '') {
            $datiAnagrafici->addChild('CodiceFiscale', $sellerTaxCode);
        }

        $anagrafica = $datiAnagrafici->addChild('Anagrafica');
        $anagrafica->addChild('Denominazione', (string) ($this->company->company_name ?? ''));
        $datiAnagrafici->addChild('RegimeFiscale', $sellerTaxRegime);

        $companyPhone = $this->normalizePhoneForXml($this->company->phone ?? null);

        if (!empty($this->company->email) || $companyPhone !== null) {
            $cont = $cedente->addChild('Contatti');
            if ($companyPhone !== null) {
                $cont->addChild('Telefono', $companyPhone);
            }
            if (!empty($this->company->email)) {
                $cont->addChild('Email', (string) $this->company->email);
            }
        }

        $sede = $cedente->addChild('Sede');
        $sede->addChild('Indirizzo', (string) ($sellerAddress->address ?? ''));
        $sede->addChild('CAP', (string) ($sellerAddress->postal_code ?? ''));
        $sede->addChild('Comune', (string) ($sellerAddress->city ?? ''));
        if (!empty($sellerAddress->province)) {
            $sede->addChild('Provincia', (string) $sellerAddress->province);
        }
        $sede->addChild('Nazione', (string) ($sellerAddress->country ?? 'IT'));

        if (!empty($this->company->rea_office) && !empty($this->company->rea_number)) {
            $rea = $cedente->addChild('IscrizioneREA');
            $rea->addChild('Ufficio', (string) $this->company->rea_office);
            $rea->addChild('NumeroREA', (string) $this->company->rea_number);
            if ($this->company->share_capital !== null) {
                $rea->addChild('CapitaleSociale', number_format((float) $this->company->share_capital, 2, '.', ''));
            }
            $rea->addChild('StatoLiquidazione', $this->company->in_liquidation ? 'LS' : 'LN');
        }

        $cessionario = $header->addChild('CessionarioCommittente');
        $datiAn = $cessionario->addChild('DatiAnagrafici');
        $customerVat = $sanitizeVat($customer->vat_number ?? null);
        if ($customerVat) {
            $idF = $datiAn->addChild('IdFiscaleIVA');
            $idF->addChild('IdPaese', 'IT');
            $idF->addChild('IdCodice', $customerVat);
        }
        if (!empty($customer->tax_code)) {
            $datiAn->addChild('CodiceFiscale', (string) $customer->tax_code);
        }

        $an = $datiAn->addChild('Anagrafica');
        $an->addChild('Denominazione', (string) ($customer->company_name ?? ''));

        $sedeC = $cessionario->addChild('Sede');
        $customerStreet = $customerAddress
            ? trim((string) (($customerAddress->street ?? '') . ' ' . ($customerAddress->street_number ?? '')))
            : '';
        $sedeC->addChild('Indirizzo', $customerStreet);
        $sedeC->addChild('CAP', (string) ($customerAddress->zip_code ?? $customerAddress->postal_code ?? ''));
        $sedeC->addChild('Comune', (string) ($customerAddress->city ?? ''));
        if (!empty($customerAddress?->province)) {
            $sedeC->addChild('Provincia', (string) $customerAddress->province);
        }
        $sedeC->addChild('Nazione', (string) ($customerAddress->country_code ?? 'IT'));

        $body = $xml->addChild('FatturaElettronicaBody');
        $body->addAttribute('xmlns', '');

        $datiGenerali = $body->addChild('DatiGenerali');
        $datiDoc = $datiGenerali->addChild('DatiGeneraliDocumento');
        $datiDoc->addChild('TipoDocumento', $this->invoice->isAdvance() ? 'TD02' : 'TD01');
        $datiDoc->addChild('Divisa', 'EUR');
        $datiDoc->addChild('Data', $this->invoice->invoice_date ? $this->invoice->invoice_date->format('Y-m-d') : now()->format('Y-m-d'));
        $datiDoc->addChild('Numero', $this->invoice->invoice_number);

        if (!$this->invoice->isAdvance() && $this->invoice->advanceInvoices->isNotEmpty()) {
            foreach ($this->invoice->advanceInvoices as $advanceInvoice) {
                $correlato = $datiGenerali->addChild('DatiDocumentiCorrelati');
                $correlato->addChild('RiferimentoNumeroLinea', '1');
                $correlato->addChild('IdDocumento', $advanceInvoice->invoice_number);
                if (!empty($advanceInvoice->invoice_date)) {
                    $correlato->addChild('Data', $advanceInvoice->invoice_date->format('Y-m-d'));
                }
            }
        }

        $datiBeni = $body->addChild('DatiBeniServizi');

        $ivaSummary = [];
        $sumImponibile = 0.0;
        $sumImposta = 0.0;
        $intentDeclarationData = null;
        $lineNumber = 1;
        foreach ($this->invoice->items as $item) {
            $line = $datiBeni->addChild('DettaglioLinee');
            $line->addChild('NumeroLinea', (string) $lineNumber++);
            $line->addChild('Descrizione', (string) ($item->nameproduct ?? optional($item->product)->name ?? ''));
            $qta = is_numeric($item->quantity) ? (float) $item->quantity : 0.0;
            $line->addChild('Quantita', number_format($qta, 3, '.', ''));
            $line->addChild('PrezzoUnitario', number_format((float) $item->price, 2, '.', ''));
            $line->addChild('PrezzoTotale', number_format((float) $item->subtotal, 2, '.', ''));
            $aliquota = (float) ($item->vat_rate ?? optional($item->product)->vat_rate ?? 22.0);
            $aliquotaFmt = number_format($aliquota, 2, '.', '');
            $natureCode = $this->resolveNatureCodeForItem($item, $aliquota);
            $line->addChild('AliquotaIVA', $aliquotaFmt);
            if ((float) $aliquotaFmt == 0.0 && $natureCode !== null) {
                $line->addChild('Natura', $natureCode);
            }
            if ($this->shouldAddIntentDeclarationData($aliquota, $natureCode)) {
                $intentDeclarationData ??= $this->getIntentDeclarationData($customer);
                $this->appendIntentDeclarationData($line, $intentDeclarationData);
            }

            foreach ($item->serials->sortBy('id') as $serial) {
                $serialNumber = trim((string) ($serial->serial_number ?? ''));
                if ($serialNumber === '') {
                    continue;
                }

                $this->appendSerialData($line, $serialNumber);
            }

            $imponibile = (float) $item->subtotal;
            $imposta = round($imponibile * ($aliquota / 100), 2);
            $sumImponibile += $imponibile;
            $sumImposta += $imposta;
            $summaryKey = $aliquotaFmt . '|' . ($natureCode ?? '');
            if (!isset($ivaSummary[$summaryKey])) {
                $ivaSummary[$summaryKey] = [
                    'aliquota' => $aliquotaFmt,
                    'natura' => $natureCode,
                    'imponibile' => 0.0,
                    'imposta' => 0.0,
                ];
            }
            $ivaSummary[$summaryKey]['imponibile'] += $imponibile;
            $ivaSummary[$summaryKey]['imposta'] += $imposta;
        }

        $advanceCompensation = 0.0;
        if (!$this->invoice->isAdvance() && $this->invoice->advanceInvoices->isNotEmpty()) {
            $advanceCompensation = (float) $this->invoice->advanceInvoices->sum(function ($advance) {
                return (float) ($advance->pivot->amount_used ?? ($advance->advance_amount ?? $advance->total ?? 0));
            });

            if ($advanceCompensation > 0) {
                $line = $datiBeni->addChild('DettaglioLinee');
                $line->addChild('NumeroLinea', (string) $lineNumber++);
                $line->addChild('Descrizione', 'Compensazione fatture di acconto');
                $line->addChild('Quantita', number_format(1, 2, '.', ''));
                $line->addChild('PrezzoUnitario', number_format(-$advanceCompensation, 2, '.', ''));
                $line->addChild('PrezzoTotale', number_format(-$advanceCompensation, 2, '.', ''));
                $line->addChild('AliquotaIVA', '0.00');
                $advanceNature = (string) TenantFatturapaSettings::current()->xml_natura_zero;
                $line->addChild('Natura', $advanceNature);

                $advanceSummaryKey = '0.00|' . $advanceNature;
                if (!isset($ivaSummary[$advanceSummaryKey])) {
                    $ivaSummary[$advanceSummaryKey] = [
                        'aliquota' => '0.00',
                        'natura' => $advanceNature,
                        'imponibile' => 0.0,
                        'imposta' => 0.0,
                    ];
                }
                $ivaSummary[$advanceSummaryKey]['imponibile'] -= $advanceCompensation;
            }
        }

        foreach ($ivaSummary as $vals) {
            $ri = $datiBeni->addChild('DatiRiepilogo');
            $ri->addChild('AliquotaIVA', $vals['aliquota']);
            if ((float) $vals['aliquota'] == 0.0 && !empty($vals['natura'])) {
                $ri->addChild('Natura', (string) $vals['natura']);
            }
            $ri->addChild('ImponibileImporto', number_format($vals['imponibile'], 2, '.', ''));
            $ri->addChild('Imposta', number_format($vals['imposta'], 2, '.', ''));
        }

        $calculatedTotal = round($sumImponibile + $sumImposta, 2);
        if ($advanceCompensation > 0) {
            $calculatedTotal = round(max(0, $calculatedTotal - $advanceCompensation), 2);
        }
        $datiDoc->addChild('ImportoTotaleDocumento', number_format($calculatedTotal, 2, '.', ''));

        return $this->normalizeCurrencyReferencesInXml((string) $xml->asXML());
    }

    public function getFileName(): string
    {
        $vat = preg_replace('/[^0-9]/', '', (string) ($this->company->vat_number ?? '00000000000'));
        $vat = str_pad(substr((string) $vat, -11), 11, '0', STR_PAD_LEFT);
        $invoiceNumber = preg_replace('/[^A-Za-z0-9]/', '', (string) ($this->invoice->invoice_number ?? $this->invoice->id ?? '001'));
        return sprintf('IT%s_%s.xml', $vat, $invoiceNumber ?: '001');
    }

    private function getProgressivoInvio(): string
    {
        $preferred = (string) TenantFatturapaSettings::current()->xml_progressivo_invio;
        if ($preferred !== '' && $preferred !== '00001') {
            return substr(preg_replace('/[^A-Za-z0-9]/', '', $preferred), 0, 10);
        }

        $seed = 'INV' . (string) ($this->invoice->id ?? now()->timestamp);
        $seed = preg_replace('/[^A-Za-z0-9]/', '', $seed);
        return substr($seed, -10);
    }

    private function resolveNatureCodeForItem($item, float $aliquota): ?string
    {
        if ((float) $aliquota !== 0.0) {
            return null;
        }

        $natureCode = trim((string) ($item->nature->nome ?? optional(optional($item->product)->nature)->nome ?? ''));

        if ($natureCode !== '') {
            return $natureCode;
        }

        return (string) TenantFatturapaSettings::current()->xml_natura_zero;
    }

    private function shouldAddIntentDeclarationData(float $aliquota, ?string $natureCode): bool
    {
        if ((float) $aliquota !== 0.0 || empty($natureCode)) {
            return false;
        }

        $normalizedNatureCode = strtoupper(trim((string) $natureCode));
        if ($normalizedNatureCode !== '' && !str_starts_with($normalizedNatureCode, 'N')) {
            $normalizedNatureCode = 'N' . $normalizedNatureCode;
        }

        return $normalizedNatureCode === 'N3.5';
    }

    private function getIntentDeclarationData($customer): array
    {
        $protocol = trim((string) ($customer->dichiarazione_intento_protocollo ?? ''));
        $date = $customer->dichiarazione_intento_data ?? null;

        if ($protocol === '' || empty($date)) {
            throw new Exception('Per le righe con Natura N3.5 il cliente deve avere protocollo e data della dichiarazione d\'intento valorizzati.');
        }

        if ($date instanceof \DateTimeInterface) {
            $formattedDate = $date->format('Y-m-d');
        } else {
            try {
                $formattedDate = (new \DateTimeImmutable((string) $date))->format('Y-m-d');
            } catch (\Throwable $e) {
                throw new Exception('Data dichiarazione d\'intento del cliente non valida.');
            }
        }

        return [
            'protocollo' => $protocol,
            'data' => $formattedDate,
        ];
    }

    private function appendIntentDeclarationData(\SimpleXMLElement $line, array $intentDeclarationData): void
    {
        $altriDati = $line->addChild('AltriDatiGestionali');
        $altriDati->addChild('TipoDato', 'INTENTO');
        $altriDati->addChild('RiferimentoTesto', (string) $intentDeclarationData['protocollo']);
        $altriDati->addChild('RiferimentoData', (string) $intentDeclarationData['data']);
    }

    private function appendSerialData(\SimpleXMLElement $line, string $serialNumber): void
    {
        $altriDati = $line->addChild('AltriDatiGestionali');
        $altriDati->addChild('TipoDato', 'SERIALE');
        $altriDati->addChild('RiferimentoTesto', $serialNumber);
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
