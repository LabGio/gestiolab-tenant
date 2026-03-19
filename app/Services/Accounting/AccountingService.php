<?php

namespace App\Services\Accounting;

use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\Invoice;
use App\Models\MovimentoContabile;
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
     * Requisiti (dal prompt):
     * - Semplificata (cassa): crea solo prima nota + scadenze (NO partita doppia)
     * - Ordinaria (competenza): crea prima nota + scritture contabili in partita doppia
     */
    public function registerPrimaNotaFromReceivedInvoice(ReceivedInvoice $invoice, ?CompanySetting $company = null): PrimaNota
    {
        $company = $company ?: CompanySetting::active();
        $regime = $this->resolveRegime($company);

        return DB::transaction(function () use ($invoice, $company, $regime) {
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

            // 2) Solo in ORDINARIA: generare partita doppia (competenza)
            if ($regime === CompanySetting::REGIME_ORDINARIA) {
                $this->generateDoubleEntryForReceivedInvoice($primaNota, $invoice, $company);
                $this->assertBalanced($primaNota);
            }

            return $primaNota;
        });
    }

    /**
     * Generazione automatica scritture contabili (ordinaria) per fattura passiva.
     *
     * Scrittura base (tipica):
     * - DARE: Costi (imponibile)
     * - DARE: IVA a credito (iva)
     * - AVERE: Debiti v/fornitori (totale)
     *
     * NB: In semplificata NON si genera nulla qui.
     */
    public function generateDoubleEntryForReceivedInvoice(PrimaNota $primaNota, ReceivedInvoice $invoice, ?CompanySetting $company = null): void
    {
        $company = $company ?: CompanySetting::active();

        // Pulizia idempotente: se la funzione viene richiamata, ricostruisce le righe.
        $primaNota->movimenti()->delete();

        $piano = PianoDeiConti::defaultFor($company);

        // Conti minimi (creati se mancanti)
        $contoCostoDefault = $this->getOrCreateSystemAccount($piano, 'purchases_expense');
        $contoIva = $this->getOrCreateSystemAccount($piano, 'vat_credit');
        $contoFornitori = $this->getOrCreateSystemAccount($piano, 'supplier_payable');

        $imponibile = (float) ($invoice->subtotal ?? 0);
        $iva = (float) ($invoice->vat_amount ?? 0);
        $totale = (float) ($invoice->total ?? 0);

        // 1) DARE costi: se esistono righe con conto_id, ripartiamo per conto.
        $lines = $invoice->lines()->get();
        $hasLines = $lines->count() > 0;

        if ($hasLines) {
            $byAccount = [];
            foreach ($lines as $line) {
                $lineImponibile = (float) ($line->imponibile ?? 0);
                if ($lineImponibile <= 0) {
                    continue;
                }
                $contoId = $line->conto_id ?: $contoCostoDefault->id;
                $byAccount[$contoId] = ($byAccount[$contoId] ?? 0) + $lineImponibile;
            }

            // Fallback: se non abbiamo imponibili sulle righe, usa testata
            if (empty($byAccount) && $imponibile > 0) {
                $byAccount[$contoCostoDefault->id] = $imponibile;
            }

            foreach ($byAccount as $contoId => $amount) {
                if ($amount <= 0) {
                    continue;
                }
                MovimentoContabile::create([
                    'prima_nota_id' => $primaNota->id,
                    'conto_id' => $contoId,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => $amount,
                    'imponibile' => $amount,
                    'iva' => 0,
                    'descrizione' => 'Costo da fattura passiva',
                ]);
            }
        } else {
            // Fallback storico
            if ($imponibile > 0) {
                MovimentoContabile::create([
                    'prima_nota_id' => $primaNota->id,
                    'conto_id' => $contoCostoDefault->id,
                    'sezione' => MovimentoContabile::SEZIONE_DARE,
                    'importo' => $imponibile,
                    'imponibile' => $imponibile,
                    'iva' => 0,
                    'descrizione' => 'Costo da fattura passiva',
                ]);
            }
        }

        // 2) DARE IVA a credito
        if ($iva > 0) {
            MovimentoContabile::create([
                'prima_nota_id' => $primaNota->id,
                'conto_id' => $contoIva->id,
                'sezione' => MovimentoContabile::SEZIONE_DARE,
                'importo' => $iva,
                'imponibile' => 0,
                'iva' => $iva,
                'descrizione' => 'IVA a credito da fattura passiva',
            ]);
        }

        // 3) AVERE debiti verso fornitore
        if ($totale > 0) {
            MovimentoContabile::create([
                'prima_nota_id' => $primaNota->id,
                'conto_id' => $contoFornitori->id,
                'sezione' => MovimentoContabile::SEZIONE_AVERE,
                'importo' => $totale,
                'descrizione' => 'Debito verso fornitore',
                'meta' => [
                    'supplier_name' => $invoice->supplier_name,
                    'supplier_vat' => $invoice->supplier_vat,
                ],
            ]);
        }

        // Nota: per casi reali (split payment, reverse charge, ritenute)
        // si estende qui creando conti dedicati e regole per calcolo movimenti.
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
     * - genera scrittura contabile solo se ordinaria (debiti fornitori a banca/cassa)
     */
    public function registerPaymentForReceivedInvoice(
        ReceivedInvoice $invoice,
        float $amount,
        array $paymentData = [],
        ?CompanySetting $company = null,
        ?Scadenza $selectedScadenza = null
    ): Pagamento {
        $company = $company ?: CompanySetting::active();
        $regime = $this->resolveRegime($company);

        return DB::transaction(function () use ($invoice, $amount, $paymentData, $company, $regime, $selectedScadenza) {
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

            // 3) Ordinaria: scrittura pagamento (debiti fornitori -> banca/cassa)
            if ($regime === CompanySetting::REGIME_ORDINARIA) {
                $this->generateDoubleEntryForSupplierPayment($primaNotaPagamento, $invoice, $amount, $paymentData, $company);
                $this->assertBalanced($primaNotaPagamento);
            }

            return $pagamento;
        });
    }

    public function registerReceiptForInvoice(
        Invoice $invoice,
        float $amount,
        array $paymentData = [],
        ?CompanySetting $company = null,
        ?Scadenza $selectedScadenza = null
    ): Pagamento {
        $company = $company ?: CompanySetting::active();
        $regime = $this->resolveRegime($company);

        return DB::transaction(function () use ($invoice, $amount, $paymentData, $company, $regime, $selectedScadenza) {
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

            if ($regime === CompanySetting::REGIME_ORDINARIA) {
                $this->generateDoubleEntryForCustomerReceipt($primaNotaIncasso, $invoice, $amount, $paymentData, $company);
                $this->assertBalanced($primaNotaIncasso);
            }

            $this->syncInvoiceStatusFromCollections($invoice);

            return $pagamento;
        });
    }

    /**
     * Partita doppia (ordinaria) per pagamento fornitore:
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
     * Risoluzione regime contabile:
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

        return Conto::query()->firstOrCreate([
            'piano_dei_conti_id' => $piano->id,
            'code' => (string) $def['code'],
        ], [
            'name' => (string) $def['name'],
            'type' => (string) $def['type'],
            'is_postable' => true,
            'is_active' => true,
        ]);
    }
}
