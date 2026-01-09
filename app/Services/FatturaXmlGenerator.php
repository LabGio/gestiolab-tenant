<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\CompanySetting;
use DOMDocument;
use DOMElement;
use Exception;
use Illuminate\Support\Carbon;

/**
 * Generatore di XML per fatture nel formato FatturaPA
 * Conforme al formato digitale standard italiano
 */
class FatturaXmlGenerator
{
    private Invoice $invoice;
    private CompanySetting $companySetting;
    private DOMDocument $xml;

    public function __construct(Invoice $invoice)
    {
        $this->invoice = $invoice->load('customer', 'items');
        $this->companySetting = CompanySetting::first() ?? throw new Exception('Configurazione aziendale non trovata');
        $this->xml = new DOMDocument('1.0', 'UTF-8');
        $this->xml->formatOutput = true;
    }

    /**
     * Genera il file XML della fattura
     */
    public function generate(): string
    {
        $root = $this->xml->createElement('p:FatturaElettronicaBody');
        $root->setAttribute('xmlns:p', 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2');
        $root->setAttribute('xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
        $root->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $root->setAttribute('xsi:schemaLocation', 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2 http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2/Schema_del_file_xml_FatturaPA_v1.2.xsd');

        $this->xml->appendChild($root);

        // Dati di trasmissione
        $root->appendChild($this->generateFattureMetaData());

        // Dati della fattura
        $root->appendChild($this->generateFatturaBody());

        return $this->xml->saveXML();
    }

    /**
     * Genera la sezione di metadati della trasmissione
     */
    private function generateFattureMetaData(): DOMElement
    {
        $element = $this->xml->createElement('FattureMetaData');

        // Versione del formato
        $versioneFormatoElement = $this->xml->createElement('Versione', '1.2');
        $element->appendChild($versioneFormatoElement);

        // Identificativo SDI
        $idSdiElement = $this->xml->createElement('IdSDI', '420');
        $element->appendChild($idSdiElement);

        return $element;
    }

    /**
     * Genera il corpo della fattura
     */
    private function generateFatturaBody(): DOMElement
    {
        $element = $this->xml->createElement('FatturaBody');

        // Dati di trasmissione
        $element->appendChild($this->generateDatiTrasmissione());

        // Dati della fattura
        $element->appendChild($this->generateDatiFattura());

        return $element;
    }

    /**
     * Genera i dati di trasmissione
     */
    private function generateDatiTrasmissione(): DOMElement
    {
        $element = $this->xml->createElement('DatiTrasmissione');

        // Identificativo trasmittente
        $idTrasmittente = $this->xml->createElement('IdTrasmittente');
        $this->addElement($idTrasmittente, 'IdPaese', $this->companySetting->company_country_code ?? 'IT');
        $this->addElement($idTrasmittente, 'IdCodice', $this->companySetting->company_vat ?? '');
        $element->appendChild($idTrasmittente);

        // Progressivo invio
        $progressivoInvio = $this->xml->createElement('ProgressivoInvio', (string)($this->invoice->id ?? '1'));
        $element->appendChild($progressivoInvio);

        // Data e ora trasmissione
        $dataOraTrasmissione = $this->xml->createElement(
            'DataOraTrasmissione',
            Carbon::now()->toIso8601String()
        );
        $element->appendChild($dataOraTrasmissione);

        // Causale trasmissione
        $causaleTrasmissione = $this->xml->createElement('CausaleTrasmissione', 'TD01');
        $element->appendChild($causaleTrasmissione);

        // Formato trasmissione
        $formattoTrasmissione = $this->xml->createElement('FormatoTrasmissione', 'FPR12');
        $element->appendChild($formattoTrasmissione);

        // Codifica caratteri
        $codificaCaratteri = $this->xml->createElement('CodificaCaratteri', 'UTF-8');
        $element->appendChild($codificaCaratteri);

        return $element;
    }

    /**
     * Genera i dati della fattura
     */
    private function generateDatiFattura(): DOMElement
    {
        $element = $this->xml->createElement('DatiFattura');

        // Tipo documento
        $tipoDocumento = $this->xml->createElement('TipoDocumento', 'TD01');
        $element->appendChild($tipoDocumento);

        // Divisa
        $divisa = $this->xml->createElement('Divisa', 'EUR');
        $element->appendChild($divisa);

        // Data fattura
        $dataFattura = $this->xml->createElement(
            'DataFattura',
            $this->invoice->invoice_date->format('Y-m-d')
        );
        $element->appendChild($dataFattura);

        // Numero fattura
        $numeroFattura = $this->xml->createElement('NumeroFattura', $this->invoice->invoice_number ?? '1');
        $element->appendChild($numeroFattura);

        // Dati mittente
        $element->appendChild($this->generateDatiMittente());

        // Dati ricevente
        $element->appendChild($this->generateDatiRicevente());

        // Totali documento
        $element->appendChild($this->generateTotaliDocumento());

        // Linee di dettaglio
        $element->appendChild($this->generateDettaglioLinee());

        return $element;
    }

    /**
     * Genera i dati del mittente (azienda)
     */
    private function generateDatiMittente(): DOMElement
    {
        $element = $this->xml->createElement('DatiMittente');

        // Dati anagrafici mittente
        $datiAnagrafici = $this->xml->createElement('DatiAnagraficiMittente');

        $idFiscaleIVA = $this->xml->createElement('IdFiscaleIVA');
        $this->addElement($idFiscaleIVA, 'IdPaese', $this->companySetting->company_country_code ?? 'IT');
        $this->addElement($idFiscaleIVA, 'IdCodice', $this->companySetting->company_vat ?? '');
        $datiAnagrafici->appendChild($idFiscaleIVA);

        // Anagrafica
        $anagrafica = $this->xml->createElement('Anagrafica');
        $this->addElement($anagrafica, 'Denominazione', $this->companySetting->company_name ?? 'Azienda');
        $datiAnagrafici->appendChild($anagrafica);

        $element->appendChild($datiAnagrafici);

        // Indirizzo mittente
        $indirizzo = $this->xml->createElement('IndirizzMittente');
        $this->addElement($indirizzo, 'Indirizzo', $this->companySetting->address ?? '');
        $this->addElement($indirizzo, 'CAP', $this->companySetting->postal_code ?? '');
        $this->addElement($indirizzo, 'Comune', $this->companySetting->city ?? '');
        $this->addElement($indirizzo, 'Provincia', $this->companySetting->province ?? '');
        $this->addElement($indirizzo, 'Nazione', $this->companySetting->company_country_code ?? 'IT');
        $element->appendChild($indirizzo);

        return $element;
    }

    /**
     * Genera i dati del ricevente (cliente)
     */
    private function generateDatiRicevente(): DOMElement
    {
        $element = $this->xml->createElement('DatiRicevente');

        // Dati anagrafici ricevente
        $datiAnagrafici = $this->xml->createElement('DatiAnagraficiRicevente');

        if ($this->invoice->customer->vat_number) {
            $idFiscaleIVA = $this->xml->createElement('IdFiscaleIVA');
            $this->addElement($idFiscaleIVA, 'IdPaese', $this->invoice->customer->country ?? 'IT');
            $this->addElement($idFiscaleIVA, 'IdCodice', $this->invoice->customer->vat_number);
            $datiAnagrafici->appendChild($idFiscaleIVA);
        } else {
            $codiceFiscale = $this->xml->createElement('CodiceFiscale', $this->invoice->customer->tax_code ?? '');
            $datiAnagrafici->appendChild($codiceFiscale);
        }

        // Anagrafica
        $anagrafica = $this->xml->createElement('Anagrafica');
        $this->addElement($anagrafica, 'Denominazione', $this->invoice->customer->company_name);
        $datiAnagrafici->appendChild($anagrafica);

        $element->appendChild($datiAnagrafici);

        // Indirizzo ricevente
        $indirizzo = $this->xml->createElement('IndirizzRicevente');
        $this->addElement($indirizzo, 'Indirizzo', $this->invoice->customer->address ?? 'N/A');
        $this->addElement($indirizzo, 'CAP', $this->invoice->customer->postal_code ?? '');
        $this->addElement($indirizzo, 'Comune', $this->invoice->customer->city ?? '');
        $this->addElement($indirizzo, 'Provincia', $this->invoice->customer->province ?? '');
        $this->addElement($indirizzo, 'Nazione', $this->invoice->customer->country ?? 'IT');
        $element->appendChild($indirizzo);

        return $element;
    }

    /**
     * Genera il dettaglio delle linee della fattura
     */
    private function generateDettaglioLinee(): DOMElement
    {
        $element = $this->xml->createElement('DettaglioLinee');

        foreach ($this->invoice->items as $index => $item) {
            $linea = $this->xml->createElement('LineavDettaglio');
            $linea->setAttribute('numero', (string)($index + 1));

            // Descrizione
            $this->addElement($linea, 'Descrizione', $item->product_name ?? $item->product->name);

            // Quantità
            $this->addElement($linea, 'Quantita', (string)$item->quantity);

            // Unità di misura
            $this->addElement($linea, 'UnitaMisura', $item->unit ?? 'PZ');

            // Prezzo unitario
            $this->addElement($linea, 'PrezzoUnitario', number_format($item->price, 2, '.', ''));

            // Importo
            $this->addElement($linea, 'ImportoLinea', number_format($item->subtotal, 2, '.', ''));

            // Aliquota IVA
            $aliquotaIva = $item->vat_rate ?? 22;
            $this->addElement($linea, 'AliquotaIVA', (string)$aliquotaIva);

            $element->appendChild($linea);
        }

        return $element;
    }

    /**
     * Genera i totali del documento
     */
    private function generateTotaliDocumento(): DOMElement
    {
        $element = $this->xml->createElement('TotaliDocumento');

        // Imponibile
        $totalItemsSubtotal = $this->invoice->items->sum('subtotal');
        $this->addElement($element, 'Imponibile', number_format($totalItemsSubtotal, 2, '.', ''));

        // Aliquota IVA (semplificato, assumendo un'aliquota singola)
        $aliquotaMedia = 22; // Default
        if ($this->invoice->items->count() > 0) {
            $aliquotaMedia = $this->invoice->items->avg('vat_rate') ?? 22;
        }
        $this->addElement($element, 'AliquotaIVA', (string)$aliquotaMedia);

        // Importo IVA
        $importoIva = $totalItemsSubtotal * ($aliquotaMedia / 100);
        $this->addElement($element, 'ImportoIVA', number_format($importoIva, 2, '.', ''));

        // Importo totale
        $totalAmount = $totalItemsSubtotal + $importoIva;
        $this->addElement($element, 'ImportoTotale', number_format($totalAmount, 2, '.', ''));

        return $element;
    }

    /**
     * Helper per aggiungere un elemento con testo
     */
    private function addElement(DOMElement $parent, string $name, string $value): void
    {
        $element = $this->xml->createElement($name, htmlspecialchars($value));
        $parent->appendChild($element);
    }

    /**
     * Ottiene il nome del file XML
     */
    public function getFileName(): string
    {
        $vat = str_replace(['IT', '-'], '', $this->companySetting->company_vat ?? 'IT00000000000');
        $invoiceNumber = str_replace('-', '', $this->invoice->invoice_number ?? '001');

        return sprintf('IT%s_%s.xml', $vat, $invoiceNumber);
    }
}
