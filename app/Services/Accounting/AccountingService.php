<?php

namespace App\Services\Accounting;

use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\Invoice;
use App\Models\MovimentoContabile;
use App\Models\Nature;
use App\Models\PianoDeiConti;
use App\Models\PrimaNota;
use App\Models\ReceivedInvoice;
use App\Models\Scadenza;
use App\Models\Pagamento;
use App\Services\InvoiceScadenzaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountingService
{
    /**
     * Registra la PRIMA NOTA a partire da una fattura passiva importata.
     *
     * La partita doppia viene sempre generata internamente.
     * Se l'azienda usa la modalità semplificata, le scritture vengono filtrate in presentazione.
     */
    public function registerPrimaNotaFromReceivedInvoice(ReceivedInvoice $invoice, ?CompanySetting $company = null): PrimaNota
    {
        $company = $company ?: CompanySetting::active();

        return DB::transaction(function () use ($invoice, $company) {
            // Evita duplicazioni: una fattura può generare più prime note nel tempo (es. pagamenti),
            // ma la registrazione "ricezione fattura" deve essere unica.
            $existing = PrimaNota::query()
                ->where('received_invoice_id', $invoice->id)
                ->where('tipo', 'ricezione_fattura_passiva')
                ->first();

            if ($existing) {
                return $existing;
            }

            $primaNota = PrimaNota::create([
                'company_setting_id' => $company?->id,
                'received_invoice_id' => $invoice->id,
                'data_registrazione' => $invoice->invoice_date ?? now()->toDateString(),
                'tipo' => 'ricezione_fattura_passiva',
                'stato' => 'posted',
                'descrizione' => 'Ricezione fattura passiva ' . ($invoice->invoice_number ?: ('#' . $invoice->id)),
                'imponibile' => $invoice->subtotal ?? 0,
                'iva' => $invoice->vat_amount ?? 0,
                'totale' => $invoice->total ?? 0,
                'controparte_nome' => $invoice->supplier_name,
                'controparte_piva' => $invoice->supplier_vat,
                'meta' => [
                    'source' => 'received_invoices',
                    'fatturapa_key' => $invoice->fatturapa_key,
                ],
            ]);

            // 1) Sempre: creare/aggiornare SCADENZE (debito vs fornitore)
            $this->syncScadenzeForReceivedInvoice($invoice, $primaNota, $company);

            // 2) Sempre: genera la partita doppia interna; l'eventuale modalità
            // semplificata agisce solo come filtro di visualizzazione.
            $this->generateDoubleEntryForReceivedInvoice($primaNota, $invoice, $company);
            $this->assertBalanced($primaNota);

            return $primaNota;
        });
    }

    public function registerPrimaNotaFromInvoice(Invoice $invoice, ?CompanySetting $company = null): PrimaNota
    {
        $invoice->assertDocumentIssued();
        $company = $company ?: CompanySetting::active();

        return DB::transaction(function () use ($invoice, $company) {
            $invoice->loadMissing(['customer', 'items.nature']);

            $primaNota = PrimaNota::query()
                ->where('invoice_id', $invoice->id)
                ->where('tipo', 'emissione_fattura_attiva')
                ->first();

            $netAmount = round((float) $invoice->items->sum(fn ($item) => (float) ($item->subtotal ?? 0)), 2);
            $vatAmount = round(max(0, (float) $invoice->total - $netAmount), 2);

            if (!$primaNota) {
                $primaNota = PrimaNota::create([
                    'company_setting_id' => $company?->id,
                    'invoice_id' => $invoice->id,
                    'data_registrazione' => $invoice->invoice_date ?? now()->toDateString(),
                    'tipo' => 'emissione_fattura_attiva',
                    'stato' => 'posted',
                    'descrizione' => 'Emissione fattura attiva ' . ($invoice->invoice_number ?: ('#' . $invoice->id)),
                    'imponibile' => $netAmount,
                    'iva' => $vatAmount,
                    'totale' => $invoice->total ?? 0,
                    'controparte_nome' => $invoice->customer?->company_name,
                    'controparte_piva' => $invoice->customer?->vat_number,
                    'meta' => [
                        'source' => 'invoices',
                        'fatturapa_key' => $invoice->fatturapa_key,
                        'fatturapa_status' => $invoice->fatturapa_status,
                        'sdi_state' => $invoice->sdi_state,
                    ],
                ]);
            } else {
                $primaNota->update([
                    'company_setting_id' => $company?->id,
                    'data_registrazione' => $invoice->invoice_date ?? $primaNota->data_registrazione,
                    'descrizione' => 'Emissione fattura attiva ' . ($invoice->invoice_number ?: ('#' . $invoice->id)),
                    'imponibile' => $netAmount,
                    'iva' => $vatAmount,
                    'totale' => $invoice->total ?? 0,
                    'controparte_nome' => $invoice->customer?->company_name,
                    'controparte_piva' => $invoice->customer?->vat_number,
                    'meta' => [
                        'source' => 'invoices',
                        'fatturapa_key' => $invoice->fatturapa_key,
                        'fatturapa_status' => $invoice->fatturapa_status,
                        'sdi_state' => $invoice->sdi_state,
                    ],
                ]);
            }

            $this->generateDoubleEntryForIssuedInvoice($primaNota, $invoice, $company);
            $this->assertBalanced($primaNota);

            return $primaNota;
        });
    }

    /**
    * Generazione automatica scritture contabili per fattura passiva.
     *
     * Scrittura base (tipica):
     * - DARE: Costi (imponibile)
     * - DARE: IVA a credito (iva)
     * - AVERE: Debiti v/fornitori (totale)
     *
    * NB: anche in semplificata le scritture vengono generate e poi filtrate in output.
     */
    public function generateDoubleEntryForReceivedInvoice(PrimaNota $primaNota, ReceivedInvoice $invoice, ?CompanySetting $company = null): void
    {
        $company = $company ?: CompanySetting::active();

        // Pulizia idempotente: se la funzione viene richiamata, ricostruisce le righe.
        $primaNota->movimenti()->delete();

        $piano = PianoDeiConti::defaultFor($company);

        $contoCostoDefault = $this->getOrCreateSystemAccount($piano, 'purchases_expense');
        $contoIvaCreditoDefault = $this->getOrCreateSystemAccount($piano, 'vat_credit');
        $contoIvaDebitoDefault = $this->getOrCreateSystemAccount($piano, 'vat_debit');
        $contoFornitori = $this->getOrCreateSystemAccount($piano, 'supplier_payable');

        $lines = $invoice->lines()->get();
        $dareEntries = [];
        $avereEntries = [];

        foreach ($lines as $line) {
            $lineImponibile = round((float) ($line->imponibile ?? 0), 2);
            if ($lineImponibile <= 0) {
                continue;
            }

            $vatCode = $this->resolveVatCodeForPurchaseLine($line, $piano);
            $expenseAccount = $line->conto_id
                ? Conto::query()->find($line->conto_id)
                : ($vatCode?->contoAcquisti ?: $contoCostoDefault);
            $expenseAccount ??= $contoCostoDefault;

            $vatCreditAccount = $vatCode?->contoIvaCredito ?: $contoIvaCreditoDefault;
            $vatDebitAccount = $vatCode?->contoIvaDebito ?: $contoIvaDebitoDefault;
            $nonDeductibleAccount = $vatCode?->contoIndetraibile ?: $expenseAccount;
            $rule = $this->resolveSpecialRule($vatCode);
            $rate = (float) ($line->aliquota_iva ?? $vatCode?->rate ?? 0);
            $lineVat = $this->calculateVatAmount($lineImponibile, $rate);
            $deductibleVat = $this->calculateDeductibleVat($lineVat, $vatCode);
            $nonDeductibleVat = round(max(0, $lineVat - $deductibleVat), 2);

            $this->pushEntry($dareEntries, [
                'conto_id' => $expenseAccount->id,
                'codice_iva_id' => $vatCode?->id,
                'sezione' => MovimentoContabile::SEZIONE_DARE,
                'importo' => $lineImponibile,
                'aliquota_iva' => $rate,
                'imponibile' => $lineImponibile,
                'iva' => 0,
                'descrizione' => 'Costo da fattura passiva',
            ]);

            if ($deductibleVat > 0) {
                $this->pushEntry($dareEntries, [
                    'conto_id' => $vatCreditAccount->id,
                    'codice_iva_id' => $vatCode?->id,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => $deductibleVat,
                    'aliquota_iva' => $rate,
                    'imponibile' => 0,
                    'iva' => $deductibleVat,
                    'descrizione' => 'IVA a credito da fattura passiva',
                ]);
            }

            if ($nonDeductibleVat > 0) {
                $this->pushEntry($dareEntries, [
                    'conto_id' => $nonDeductibleAccount->id,
                    'codice_iva_id' => $vatCode?->id,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => $nonDeductibleVat,
                    'aliquota_iva' => $rate,
                    'imponibile' => 0,
                    'iva' => $nonDeductibleVat,
                    'descrizione' => 'IVA indetraibile da fattura passiva',
                ]);
            }

            $this->pushEntry($avereEntries, [
                'conto_id' => $contoFornitori->id,
                'codice_iva_id' => $vatCode?->id,
                'sezione' => MovimentoContabile::SEZIONE_AVERE,
                'importo' => $rule === CodiceIva::SPECIAL_RULE_REVERSE_CHARGE
                    ? $lineImponibile
                    : round($lineImponibile + $lineVat, 2),
                'aliquota_iva' => $rate,
                'imponibile' => $lineImponibile,
                'iva' => $rule === CodiceIva::SPECIAL_RULE_REVERSE_CHARGE ? 0 : $lineVat,
                'descrizione' => 'Debito verso fornitore',
                'meta' => [
                    'supplier_name' => $invoice->supplier_name,
                    'supplier_vat' => $invoice->supplier_vat,
                ],
            ]);

            if ($rule === CodiceIva::SPECIAL_RULE_REVERSE_CHARGE && $lineVat > 0) {
                $this->pushEntry($avereEntries, [
                    'conto_id' => $vatDebitAccount->id,
                    'codice_iva_id' => $vatCode?->id,
                    'sezione' => MovimentoContabile::SEZIONE_AVERE,
                    'importo' => $lineVat,
                    'aliquota_iva' => $rate,
                    'imponibile' => 0,
                    'iva' => $lineVat,
                    'descrizione' => 'IVA a debito per reverse charge',
                ]);
            }
        }

        if (empty($dareEntries) && (float) ($invoice->subtotal ?? 0) > 0) {
            $this->pushEntry($dareEntries, [
                'conto_id' => $contoCostoDefault->id,
                'codice_iva_id' => null,
                'sezione' => MovimentoContabile::SEZIONE_DARE,
                'importo' => (float) $invoice->subtotal,
                'aliquota_iva' => null,
                'imponibile' => (float) $invoice->subtotal,
                'iva' => 0,
                'descrizione' => 'Costo da fattura passiva',
            ]);

            if ((float) ($invoice->vat_amount ?? 0) > 0) {
                $this->pushEntry($dareEntries, [
                    'conto_id' => $contoIvaCreditoDefault->id,
                    'codice_iva_id' => null,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => (float) $invoice->vat_amount,
                    'aliquota_iva' => null,
                    'imponibile' => 0,
                    'iva' => (float) $invoice->vat_amount,
                    'descrizione' => 'IVA a credito da fattura passiva',
                ]);
            }

            $this->pushEntry($avereEntries, [
                'conto_id' => $contoFornitori->id,
                'codice_iva_id' => null,
                'sezione' => MovimentoContabile::SEZIONE_AVERE,
                'importo' => (float) ($invoice->total ?? 0),
                'aliquota_iva' => null,
                'imponibile' => (float) ($invoice->subtotal ?? 0),
                'iva' => (float) ($invoice->vat_amount ?? 0),
                'descrizione' => 'Debito verso fornitore',
            ]);
        }

        $this->reconcileEntryCollections($dareEntries, $avereEntries);
        $this->persistEntryCollection($primaNota, $dareEntries);
        $this->persistEntryCollection($primaNota, $avereEntries);
    }

    public function generateDoubleEntryForIssuedInvoice(PrimaNota $primaNota, Invoice $invoice, ?CompanySetting $company = null): void
    {
        $company = $company ?: CompanySetting::active();

        $primaNota->movimenti()->delete();

        $piano = PianoDeiConti::defaultFor($company);
        $contoClienti = $this->getOrCreateSystemAccount($piano, 'customer_receivable');
        $contoSplitPayment = $this->getOrCreateSystemAccount($piano, 'split_payment_vat');
        $contoRicaviDefault = $this->getOrCreateSystemAccount($piano, 'sales_revenue');
        $contoIvaDefault = $this->getOrCreateSystemAccount($piano, 'vat_debit');

        $items = $invoice->items()->with('nature')->get();
        $dareEntries = [];
        $avereEntries = [];

        foreach ($items as $item) {
            $lineNet = (float) ($item->subtotal ?? 0);
            if ($lineNet <= 0) {
                continue;
            }

            $vatCode = $this->resolveVatCodeForSalesItem($item, $piano);
            $revenueAccount = $item->conto_id
                ? Conto::query()->find($item->conto_id)
                : ($vatCode?->contoVendite ?: $contoRicaviDefault);
            $revenueAccount ??= $contoRicaviDefault;
            $rule = $this->resolveSpecialRule($vatCode);
            $rate = (float) ($item->vat_rate ?? $vatCode?->rate ?? 0);
            $lineVat = $rule === CodiceIva::SPECIAL_RULE_REVERSE_CHARGE
                ? 0.0
                : $this->calculateVatAmount($lineNet, $rate);

            $this->pushEntry($avereEntries, [
                'conto_id' => $revenueAccount->id,
                'codice_iva_id' => $vatCode?->id,
                'sezione' => MovimentoContabile::SEZIONE_AVERE,
                'importo' => $lineNet,
                'aliquota_iva' => $rate,
                'imponibile' => $lineNet,
                'iva' => 0,
                'descrizione' => 'Ricavo da fattura attiva',
            ]);

            if ($rule === CodiceIva::SPECIAL_RULE_SPLIT_PAYMENT && $lineVat > 0) {
                $this->pushEntry($dareEntries, [
                    'conto_id' => $contoClienti->id,
                    'codice_iva_id' => $vatCode?->id,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => $lineNet,
                    'aliquota_iva' => $rate,
                    'imponibile' => $lineNet,
                    'iva' => 0,
                    'descrizione' => 'Credito verso cliente',
                    'meta' => [
                        'customer_name' => $invoice->customer?->company_name,
                        'customer_vat' => $invoice->customer?->vat_number,
                    ],
                ]);

                $this->pushEntry($dareEntries, [
                    'conto_id' => $contoSplitPayment->id,
                    'codice_iva_id' => $vatCode?->id,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => $lineVat,
                    'aliquota_iva' => $rate,
                    'imponibile' => 0,
                    'iva' => $lineVat,
                    'descrizione' => 'IVA split payment',
                ]);
            } else {
                $this->pushEntry($dareEntries, [
                    'conto_id' => $contoClienti->id,
                    'codice_iva_id' => $vatCode?->id,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => round($lineNet + $lineVat, 2),
                    'aliquota_iva' => $rate,
                    'imponibile' => $lineNet,
                    'iva' => $lineVat,
                    'descrizione' => 'Credito verso cliente',
                    'meta' => [
                        'customer_name' => $invoice->customer?->company_name,
                        'customer_vat' => $invoice->customer?->vat_number,
                    ],
                ]);
            }

            if ($lineVat > 0) {
                $vatAccount = $vatCode?->contoIvaDebito ?: $contoIvaDefault;
                $this->pushEntry($avereEntries, [
                    'conto_id' => $vatAccount->id,
                    'codice_iva_id' => $vatCode?->id,
                    'sezione' => MovimentoContabile::SEZIONE_AVERE,
                    'importo' => $lineVat,
                    'aliquota_iva' => $rate,
                    'imponibile' => 0,
                    'iva' => $lineVat,
                    'descrizione' => $rule === CodiceIva::SPECIAL_RULE_SPLIT_PAYMENT
                        ? 'IVA a debito split payment'
                        : 'IVA a debito da fattura attiva',
                ]);
            }
        }

        if (empty($dareEntries) && (float) $invoice->total > 0) {
            $this->pushEntry($dareEntries, [
                'conto_id' => $contoClienti->id,
                'codice_iva_id' => null,
                'sezione' => MovimentoContabile::SEZIONE_DARE,
                'importo' => round((float) $invoice->total, 2),
                'aliquota_iva' => null,
                'imponibile' => round((float) $invoice->total, 2),
                'iva' => 0,
                'descrizione' => 'Credito verso cliente',
            ]);

            $this->pushEntry($avereEntries, [
                'conto_id' => $contoRicaviDefault->id,
                'codice_iva_id' => null,
                'sezione' => MovimentoContabile::SEZIONE_AVERE,
                'importo' => round((float) $invoice->total, 2),
                'aliquota_iva' => null,
                'imponibile' => round((float) $invoice->total, 2),
                'iva' => 0,
                'descrizione' => 'Ricavo da fattura attiva',
            ]);
        }

        $this->reconcileEntryCollections($dareEntries, $avereEntries);
        $this->persistEntryCollection($primaNota, $dareEntries);
        $this->persistEntryCollection($primaNota, $avereEntries);
    }

    /**
     * Gestione IVA e debito fornitore (sintesi):
     * - IVA a credito è un'ATTIVITÀ (conto "vat_credit")
     * - Il debito fornitore è una PASSIVITÀ (conto "supplier_payable")
     * - Il costo (imponibile) è un COSTO (conto "purchases_expense")
     */
    public function syncScadenzeForReceivedInvoice(ReceivedInvoice $invoice, PrimaNota $primaNota, ?CompanySetting $company = null): Scadenza
    {
        $company = $company ?: CompanySetting::active();

        // Strategia minimale: 1 scadenza = totale fattura, con data scadenza = invoice_date + 30gg.
        // Estensione futura: leggere condizioni pagamento da XML/metadati (es. 30/60/90gg, rate).
        $dataScadenza = ($invoice->invoice_date ? $invoice->invoice_date->copy() : now())
            ->addDays(30)
            ->toDateString();

        $scadenza = Scadenza::query()
            ->where('received_invoice_id', $invoice->id)
            ->orderByDesc('id')
            ->first();

        if ($scadenza) {
            // Aggiorna importo se cambia (idempotente)
            $scadenza->update([
                'company_setting_id' => $company?->id,
                'prima_nota_id' => $primaNota->id,
                'data_scadenza' => $dataScadenza,
                'importo' => $invoice->total ?? 0,
            ]);

            return $scadenza;
        }

        return Scadenza::create([
            'company_setting_id' => $company?->id,
            'received_invoice_id' => $invoice->id,
            'prima_nota_id' => $primaNota->id,
            'data_scadenza' => $dataScadenza,
            'importo' => $invoice->total ?? 0,
            'importo_pagato' => 0,
            'stato' => 'open',
            'descrizione' => 'Scadenza fattura passiva ' . ($invoice->invoice_number ?: ('#' . $invoice->id)),
        ]);
    }

    /**
     * Registra un pagamento di fornitore:
     * - chiude/aggiorna scadenza
     * - registra la prima nota di pagamento (sempre)
    * - genera sempre la scrittura contabile interna (debiti fornitori a banca/cassa)
     */
    public function registerPaymentForReceivedInvoice(
        ReceivedInvoice $invoice,
        float $amount,
        array $paymentData = [],
        ?CompanySetting $company = null,
        ?Scadenza $selectedScadenza = null
    ): Pagamento {
        $company = $company ?: CompanySetting::active();

        return DB::transaction(function () use ($invoice, $amount, $paymentData, $company, $selectedScadenza) {
            $scadenza = $selectedScadenza
                ? $this->resolveReceivedInvoiceScadenza($invoice, $selectedScadenza)
                : $this->findOpenReceivedInvoiceScadenza($invoice);

            if (!$scadenza) {
                // Se non esiste una scadenza (dati storici), la creiamo al volo.
                $primaNotaTmp = PrimaNota::create([
                    'company_setting_id' => $company?->id,
                    'received_invoice_id' => $invoice->id,
                    'data_registrazione' => now()->toDateString(),
                    'tipo' => 'system_fix_scadenza',
                    'stato' => 'posted',
                    'descrizione' => 'Creazione scadenza mancante',
                    'imponibile' => $invoice->subtotal ?? 0,
                    'iva' => $invoice->vat_amount ?? 0,
                    'totale' => $invoice->total ?? 0,
                ]);
                $scadenza = $this->syncScadenzeForReceivedInvoice($invoice, $primaNotaTmp, $company);
            }

            if ($amount > (float) $scadenza->residuo) {
                throw new \InvalidArgumentException('L\'importo supera il residuo della scadenza selezionata.');
            }

            // 1) Prima nota pagamento (input comune)
            $primaNotaPagamento = PrimaNota::create([
                'company_setting_id' => $company?->id,
                'received_invoice_id' => $invoice->id,
                'data_registrazione' => $paymentData['data_pagamento'] ?? now()->toDateString(),
                'tipo' => 'pagamento_fornitore',
                'stato' => 'posted',
                'descrizione' => 'Pagamento fornitore per fattura ' . ($invoice->invoice_number ?: ('#' . $invoice->id)),
                'totale' => $amount,
                'controparte_nome' => $invoice->supplier_name,
                'controparte_piva' => $invoice->supplier_vat,
                'meta' => [
                    'metodo' => $paymentData['metodo'] ?? null,
                    'strumento' => $paymentData['strumento'] ?? null,
                    'riferimento' => $paymentData['riferimento'] ?? null,
                ],
            ]);

            // 2) Pagamento + allocazione su scadenza
            $pagamento = Pagamento::create([
                'company_setting_id' => $company?->id,
                'received_invoice_id' => $invoice->id,
                'prima_nota_id' => $primaNotaPagamento->id,
                'data_pagamento' => $paymentData['data_pagamento'] ?? now()->toDateString(),
                'importo' => $amount,
                'metodo' => $paymentData['metodo'] ?? null,
                'strumento' => $paymentData['strumento'] ?? null,
                'riferimento' => $paymentData['riferimento'] ?? null,
                'note' => $paymentData['note'] ?? null,
            ]);

            $alloc = min($amount, (float) $scadenza->residuo);
            $pagamento->scadenze()->attach($scadenza->id, ['importo_allocato' => $alloc]);

            $scadenza->importo_pagato = (float) $scadenza->importo_pagato + $alloc;
            $residuo = (float) $scadenza->importo - (float) $scadenza->importo_pagato;
            $scadenza->stato = $residuo <= 0.00001 ? 'paid' : 'partial';
            $scadenza->save();

            $this->syncReceivedInvoiceArchiveStatus($invoice);

            // 3) Sempre: scrittura pagamento (debiti fornitori -> banca/cassa)
            $this->generateDoubleEntryForSupplierPayment($primaNotaPagamento, $invoice, $amount, $paymentData, $company);
            $this->assertBalanced($primaNotaPagamento);

            return $pagamento;
        });
    }

    public function syncReceivedInvoiceArchiveStatus(ReceivedInvoice $invoice): bool
    {
        $invoice->unsetRelation('scadenze');
        $invoice->load('scadenze');

        if (! $invoice->shouldBeArchived()) {
            return false;
        }

        $invoice->markAsArchived();

        return true;
    }

    public function registerReceiptForInvoice(
        Invoice $invoice,
        float $amount,
        array $paymentData = [],
        ?CompanySetting $company = null,
        ?Scadenza $selectedScadenza = null
    ): Pagamento {
        $invoice->assertDocumentIssued();
        $company = $company ?: CompanySetting::active();

        return DB::transaction(function () use ($invoice, $amount, $paymentData, $company, $selectedScadenza) {
            $invoice->loadMissing('customer');

            $scadenza = $selectedScadenza
                ? $this->resolveInvoiceScadenza($invoice, $selectedScadenza)
                : $this->findOpenInvoiceScadenza($invoice);

            if (!$scadenza) {
                (new InvoiceScadenzaService())->syncForInvoice($invoice->fresh(['paymentMethod', 'payments', 'advanceRelations']));
                $scadenza = $selectedScadenza
                    ? $this->resolveInvoiceScadenza($invoice->fresh(), $selectedScadenza->fresh())
                    : $this->findOpenInvoiceScadenza($invoice->fresh());
            }

            if (!$scadenza) {
                throw new \RuntimeException('Nessuna scadenza aperta disponibile per questa fattura.');
            }

            if ($amount > (float) $scadenza->residuo) {
                throw new \InvalidArgumentException('L\'importo supera il residuo della scadenza selezionata.');
            }

            $primaNotaIncasso = PrimaNota::create([
                'company_setting_id' => $company?->id,
                'invoice_id' => $invoice->id,
                'data_registrazione' => $paymentData['data_pagamento'] ?? now()->toDateString(),
                'tipo' => 'incasso_cliente',
                'stato' => 'posted',
                'descrizione' => 'Incasso cliente per fattura ' . ($invoice->invoice_number ?: ('#' . $invoice->id)),
                'totale' => $amount,
                'controparte_nome' => $invoice->customer?->company_name,
                'controparte_piva' => $invoice->customer?->vat_number,
                'meta' => [
                    'metodo' => $paymentData['metodo'] ?? null,
                    'strumento' => $paymentData['strumento'] ?? null,
                    'riferimento' => $paymentData['riferimento'] ?? null,
                ],
            ]);

            $pagamento = Pagamento::create([
                'company_setting_id' => $company?->id,
                'invoice_id' => $invoice->id,
                'prima_nota_id' => $primaNotaIncasso->id,
                'data_pagamento' => $paymentData['data_pagamento'] ?? now()->toDateString(),
                'importo' => $amount,
                'metodo' => $paymentData['metodo'] ?? null,
                'strumento' => $paymentData['strumento'] ?? null,
                'riferimento' => $paymentData['riferimento'] ?? null,
                'note' => $paymentData['note'] ?? null,
            ]);

            $pagamento->scadenze()->attach($scadenza->id, ['importo_allocato' => $amount]);

            $scadenza->importo_pagato = (float) $scadenza->importo_pagato + $amount;
            $residuo = (float) $scadenza->importo - (float) $scadenza->importo_pagato;
            $scadenza->stato = $residuo <= 0.00001 ? 'paid' : 'partial';
            $scadenza->save();

            $this->generateDoubleEntryForCustomerReceipt($primaNotaIncasso, $invoice, $amount, $paymentData, $company);
            $this->assertBalanced($primaNotaIncasso);

            $this->syncInvoiceStatusFromCollections($invoice);

            return $pagamento;
        });
    }

    /**
    * Partita doppia per pagamento fornitore:
     * - DARE: Debiti v/fornitori
     * - AVERE: Banca o Cassa
     */
    public function generateDoubleEntryForSupplierPayment(
        PrimaNota $primaNotaPagamento,
        ReceivedInvoice $invoice,
        float $amount,
        array $paymentData = [],
        ?CompanySetting $company = null
    ): void {
        $company = $company ?: CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $primaNotaPagamento->movimenti()->delete();

        $contoFornitori = $this->getOrCreateSystemAccount($piano, 'supplier_payable');

        $strumento = strtolower((string) ($paymentData['strumento'] ?? 'banca'));
        $bankOrCashKey = str_contains($strumento, 'cassa') || str_contains($strumento, 'contant')
            ? 'cash'
            : 'bank';
        $contoBancaOCassa = $this->getOrCreateSystemAccount($piano, $bankOrCashKey);

        MovimentoContabile::create([
            'prima_nota_id' => $primaNotaPagamento->id,
            'conto_id' => $contoFornitori->id,
            'sezione' => MovimentoContabile::SEZIONE_DARE,
            'importo' => $amount,
            'descrizione' => 'Chiusura debito fornitore',
            'meta' => [
                'supplier_name' => $invoice->supplier_name,
                'supplier_vat' => $invoice->supplier_vat,
            ],
        ]);

        MovimentoContabile::create([
            'prima_nota_id' => $primaNotaPagamento->id,
            'conto_id' => $contoBancaOCassa->id,
            'sezione' => MovimentoContabile::SEZIONE_AVERE,
            'importo' => $amount,
            'descrizione' => 'Uscita ' . ($bankOrCashKey === 'cash' ? 'cassa' : 'banca'),
        ]);
    }

    public function generateDoubleEntryForCustomerReceipt(
        PrimaNota $primaNotaIncasso,
        Invoice $invoice,
        float $amount,
        array $paymentData = [],
        ?CompanySetting $company = null
    ): void {
        $company = $company ?: CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $primaNotaIncasso->movimenti()->delete();

        $contoClienti = $this->getOrCreateSystemAccount($piano, 'customer_receivable');

        $strumento = strtolower((string) ($paymentData['strumento'] ?? 'banca'));
        $bankOrCashKey = str_contains($strumento, 'cassa') || str_contains($strumento, 'contant')
            ? 'cash'
            : 'bank';
        $contoBancaOCassa = $this->getOrCreateSystemAccount($piano, $bankOrCashKey);

        MovimentoContabile::create([
            'prima_nota_id' => $primaNotaIncasso->id,
            'conto_id' => $contoBancaOCassa->id,
            'sezione' => MovimentoContabile::SEZIONE_DARE,
            'importo' => $amount,
            'descrizione' => 'Entrata ' . ($bankOrCashKey === 'cash' ? 'cassa' : 'banca'),
        ]);

        MovimentoContabile::create([
            'prima_nota_id' => $primaNotaIncasso->id,
            'conto_id' => $contoClienti->id,
            'sezione' => MovimentoContabile::SEZIONE_AVERE,
            'importo' => $amount,
            'descrizione' => 'Chiusura credito cliente',
            'meta' => [
                'customer_name' => $invoice->customer?->company_name,
                'customer_vat' => $invoice->customer?->vat_number,
            ],
        ]);
    }

    private function findOpenReceivedInvoiceScadenza(ReceivedInvoice $invoice): ?Scadenza
    {
        return Scadenza::query()
            ->where('received_invoice_id', $invoice->id)
            ->whereIn('stato', ['open', 'partial'])
            ->orderBy('data_scadenza')
            ->orderBy('id')
            ->first();
    }

    private function resolveReceivedInvoiceScadenza(ReceivedInvoice $invoice, Scadenza $scadenza): ?Scadenza
    {
        return Scadenza::query()
            ->whereKey($scadenza->id)
            ->where('received_invoice_id', $invoice->id)
            ->whereIn('stato', ['open', 'partial'])
            ->first();
    }

    private function findOpenInvoiceScadenza(Invoice $invoice): ?Scadenza
    {
        return Scadenza::query()
            ->where('invoice_id', $invoice->id)
            ->whereIn('stato', ['open', 'partial'])
            ->orderBy('data_scadenza')
            ->orderBy('id')
            ->first();
    }

    private function resolveInvoiceScadenza(Invoice $invoice, ?Scadenza $scadenza): ?Scadenza
    {
        if (!$scadenza) {
            return null;
        }

        return Scadenza::query()
            ->whereKey($scadenza->id)
            ->where('invoice_id', $invoice->id)
            ->whereIn('stato', ['open', 'partial'])
            ->first();
    }

    private function syncInvoiceStatusFromCollections(Invoice $invoice): void
    {
        $invoice->loadMissing('payments', 'scadenze');

        $openScadenze = $invoice->scadenze->whereIn('stato', ['open', 'partial'])->count();
        $paymentsTotal = (float) $invoice->payments->sum('importo');

        if ($invoice->scadenze->isNotEmpty() && $openScadenze === 0) {
            $invoice->status = 'paid';
        } elseif ($paymentsTotal > 0) {
            $invoice->status = 'partially_paid';
        }

        $invoice->save();
    }

    /**
     * Controllo quadratura scritture: somma DARE == somma AVERE.
     */
    public function assertBalanced(PrimaNota $primaNota): void
    {
        $dare = (float) $primaNota->movimenti()->where('sezione', MovimentoContabile::SEZIONE_DARE)->sum('importo');
        $avere = (float) $primaNota->movimenti()->where('sezione', MovimentoContabile::SEZIONE_AVERE)->sum('importo');

        // tolleranza 1 centesimo
        if (abs($dare - $avere) > 0.01) {
            Log::warning('Scritture non quadrate', [
                'prima_nota_id' => $primaNota->id,
                'dare' => $dare,
                'avere' => $avere,
            ]);

            throw new \RuntimeException('Scritture non quadrate: dare=' . $dare . ' avere=' . $avere);
        }
    }

    /**
    * Risoluzione modalità di presentazione contabile:
    * - prima prova su company_settings.regime_contabile
    * - fallback su .env (ACCOUNTING_DEFAULT_REGIME) tramite config/accounting.php
     */
    public function resolveRegime(?CompanySetting $company): string
    {
        $value = $company?->regime_contabile;

        if (is_string($value) && $value !== '') {
            return $value;
        }

        return (string) config('accounting.default_regime', CompanySetting::REGIME_SEMPLIFICATA);
    }

    /**
     * Crea (se manca) il conto di sistema richiesto sul piano dei conti.
     */
    public function getOrCreateSystemAccount(PianoDeiConti $piano, string $key): Conto
    {
        $map = (array) config('accounting.system_accounts', []);
        $def = $map[$key] ?? null;

        if (!is_array($def) || empty($def['code']) || empty($def['name']) || empty($def['type'])) {
            throw new \InvalidArgumentException('Conto di sistema non definito: ' . $key);
        }

        $existing = Conto::query()
            ->where('piano_dei_conti_id', $piano->id)
            ->where(function ($query) use ($key, $def) {
                $query->where('system_key', $key)
                    ->orWhere('code', (string) $def['code']);
            })
            ->first();

        if ($existing) {
            if ($existing->system_key !== $key) {
                $existing->system_key = $key;
                $existing->save();
            }

            return $existing;
        }

        return Conto::query()->create([
            'piano_dei_conti_id' => $piano->id,
            'code' => (string) $def['code'],
            'name' => (string) $def['name'],
            'description' => (string) $def['name'],
            'type' => (string) $def['type'],
            'level' => 4,
            'system_key' => $key,
            'is_postable' => true,
            'is_active' => true,
        ]);
    }

    private function resolveVatCodeForPurchaseLine(object $line, PianoDeiConti $piano): ?CodiceIva
    {
        if (!empty($line->codice_iva_id)) {
            return CodiceIva::query()->find($line->codice_iva_id);
        }

        $nature = trim((string) ($line->natura_iva ?? ''));
        $rate = (float) ($line->aliquota_iva ?? 0);

        return $this->resolveVatCode('purchase', $rate, $nature)
            ?: $this->resolveVatCode('both', $rate, $nature)
            ?: $this->resolveFallbackVatCode($piano, 'purchase', $rate);
    }

    private function resolveVatCodeForSalesItem(object $item, PianoDeiConti $piano): ?CodiceIva
    {
        if (!empty($item->codice_iva_id)) {
            return CodiceIva::query()->find($item->codice_iva_id);
        }

        $nature = '';
        if (!empty($item->nature?->nome)) {
            $nature = (string) $item->nature->nome;
        } elseif (!empty($item->nature_id)) {
            $nature = (string) (Nature::query()->whereKey($item->nature_id)->value('nome') ?? '');
        }

        $rate = (float) ($item->vat_rate ?? 0);

        return $this->resolveVatCode('sale', $rate, $nature)
            ?: $this->resolveVatCode('both', $rate, $nature)
            ?: $this->resolveFallbackVatCode($piano, 'sale', $rate);
    }

    private function resolveVatCode(string $scope, float $rate, string $nature = ''): ?CodiceIva
    {
        $query = CodiceIva::query()
            ->where('is_active', true)
            ->where('scope', $scope)
            ->where('rate', round($rate, 2));

        if ($nature !== '') {
            $exact = (clone $query)->where('nature', $nature)->first();
            if ($exact) {
                return $exact;
            }

            $prefix = explode('.', $nature)[0] ?? $nature;
            return (clone $query)
                ->where(function ($builder) use ($prefix) {
                    $builder->where('nature', $prefix)
                        ->orWhere('nature', 'like', $prefix . '.%');
                })
                ->first();
        }

        return $query->whereNull('nature')->first();
    }

    private function resolveFallbackVatCode(PianoDeiConti $piano, string $scope, float $rate): ?CodiceIva
    {
        $scope = $scope === 'purchase' ? 'purchase' : 'sale';
        $defaultAccountKey = $scope === 'purchase' ? 'purchases_expense' : 'sales_revenue';
        $vatAccountKey = $scope === 'purchase' ? 'vat_credit' : 'vat_debit';

        $payload = [
            'description' => ucfirst($scope === 'purchase' ? 'Acquisto' : 'Vendita') . ' ' . number_format($rate, 2, '.', '') . '%',
            'rate' => round($rate, 2),
            'nature' => null,
            'scope' => $scope,
            'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
            'detraibilita_percent' => 100,
            'is_active' => true,
        ];

        if ($scope === 'purchase') {
            $payload['conto_acquisti_id'] = $this->getOrCreateSystemAccount($piano, $defaultAccountKey)->id;
            $payload['conto_iva_credito_id'] = $rate > 0 ? $this->getOrCreateSystemAccount($piano, $vatAccountKey)->id : null;
        } else {
            $payload['conto_vendite_id'] = $this->getOrCreateSystemAccount($piano, $defaultAccountKey)->id;
            $payload['conto_iva_debito_id'] = $rate > 0 ? $this->getOrCreateSystemAccount($piano, $vatAccountKey)->id : null;
        }

        return CodiceIva::query()->firstOrCreate([
            'code' => strtoupper($scope === 'purchase' ? 'AUTOA' : 'AUTOV') . str_replace('.', '', number_format($rate, 2, '.', '')),
        ], $payload);
    }

    private function calculateVatAmount(float $netAmount, float $rate): float
    {
        if ($netAmount <= 0 || $rate <= 0) {
            return 0;
        }

        return round($netAmount * ($rate / 100), 2);
    }

    private function calculateDeductibleVat(float $lineVat, ?CodiceIva $vatCode): float
    {
        if ($lineVat <= 0) {
            return 0;
        }

        $percent = $vatCode ? (float) ($vatCode->detraibilita_percent ?? 100) : 100.0;
        $percent = max(0, min(100, $percent));

        return round($lineVat * ($percent / 100), 2);
    }

    private function resolveSpecialRule(?CodiceIva $vatCode): string
    {
        $rule = (string) ($vatCode->special_rule ?? CodiceIva::SPECIAL_RULE_ORDINARY);

        return in_array($rule, [
            CodiceIva::SPECIAL_RULE_ORDINARY,
            CodiceIva::SPECIAL_RULE_SPLIT_PAYMENT,
            CodiceIva::SPECIAL_RULE_REVERSE_CHARGE,
        ], true) ? $rule : CodiceIva::SPECIAL_RULE_ORDINARY;
    }

    private function pushEntry(array &$entries, array $payload): void
    {
        $amount = round((float) ($payload['importo'] ?? 0), 2);
        if ($amount <= 0) {
            return;
        }

        $payload['importo'] = $amount;
        $payload['imponibile'] = round((float) ($payload['imponibile'] ?? 0), 2);
        $payload['iva'] = round((float) ($payload['iva'] ?? 0), 2);
        $payload['aliquota_iva'] = isset($payload['aliquota_iva']) ? (float) $payload['aliquota_iva'] : null;

        $key = implode('|', [
            $payload['sezione'] ?? '',
            $payload['conto_id'] ?? '',
            $payload['codice_iva_id'] ?? 0,
            $payload['descrizione'] ?? '',
            $payload['aliquota_iva'] ?? 'null',
        ]);

        if (!isset($entries[$key])) {
            $entries[$key] = $payload;
            return;
        }

        $entries[$key]['importo'] = round((float) $entries[$key]['importo'] + $amount, 2);
        $entries[$key]['imponibile'] = round((float) $entries[$key]['imponibile'] + (float) ($payload['imponibile'] ?? 0), 2);
        $entries[$key]['iva'] = round((float) $entries[$key]['iva'] + (float) ($payload['iva'] ?? 0), 2);
    }

    private function reconcileEntryCollections(array &$dareEntries, array &$avereEntries): void
    {
        $dareTotal = round((float) collect($dareEntries)->sum('importo'), 2);
        $avereTotal = round((float) collect($avereEntries)->sum('importo'), 2);
        $residual = round($dareTotal - $avereTotal, 2);

        if (abs($residual) < 0.01 || abs($residual) > 0.05) {
            return;
        }

        if ($residual > 0 && !empty($avereEntries)) {
            $key = array_key_first($avereEntries);
            $avereEntries[$key]['importo'] = round((float) $avereEntries[$key]['importo'] + $residual, 2);
            return;
        }

        if ($residual < 0 && !empty($dareEntries)) {
            $key = array_key_first($dareEntries);
            $dareEntries[$key]['importo'] = round((float) $dareEntries[$key]['importo'] + abs($residual), 2);
        }
    }

    private function persistEntryCollection(PrimaNota $primaNota, array $entries): void
    {
        foreach ($entries as $entry) {
            MovimentoContabile::create([
                'prima_nota_id' => $primaNota->id,
                'conto_id' => $entry['conto_id'],
                'codice_iva_id' => $entry['codice_iva_id'] ?? null,
                'sezione' => $entry['sezione'],
                'importo' => $entry['importo'],
                'aliquota_iva' => $entry['aliquota_iva'],
                'imponibile' => $entry['imponibile'] ?? 0,
                'iva' => $entry['iva'] ?? 0,
                'descrizione' => $entry['descrizione'],
                'meta' => $entry['meta'] ?? null,
            ]);
        }
    }

    private function reconcileGroupedAmounts(array &$baseAmounts, array &$vatAmounts, float $documentTotal): void
    {
        $baseTotal = round((float) collect($baseAmounts)->sum('amount'), 2);
        $vatTotal = round((float) collect($vatAmounts)->sum('amount'), 2);
        $residual = round($documentTotal - ($baseTotal + $vatTotal), 2);

        if (abs($residual) <= 0.01) {
            return;
        }

        if (!empty($vatAmounts)) {
            $firstKey = array_key_first($vatAmounts);
            $vatAmounts[$firstKey]['amount'] = round((float) $vatAmounts[$firstKey]['amount'] + $residual, 2);
            return;
        }

        if (!empty($baseAmounts)) {
            $firstKey = array_key_first($baseAmounts);
            $baseAmounts[$firstKey]['amount'] = round((float) $baseAmounts[$firstKey]['amount'] + $residual, 2);
        }
    }
}
