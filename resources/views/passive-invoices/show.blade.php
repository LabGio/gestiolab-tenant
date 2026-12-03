@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $statusLabels = [
            'received' => 'RICEVUTA',
            'partially_processed' => 'PARZIALMENTE PROCESSATA',
            'processed' => 'PROCESSATA',
            'archived' => 'ARCHIVIATA',
        ];

        $modeLabels = [
            'auto' => 'Automatica',
            'manual' => 'Manuale',
        ];

        $lines = ($invoice->lines ?? collect())
            ->filter(fn($l) => abs((float)($l->imponibile ?? 0)) >= 0.00001)
            ->values();
        $lineCount = $lines->count();
        $inventoryLinesCount = $lines->where('inventory_enabled', true)->count();
        $manualLinesCount = $lines->filter(function ($line) {
            return ($line->accounting_mode ?? 'auto') === 'manual' || ($line->inventory_mode ?? 'auto') === 'manual';
        })->count();
        $isNoProduct = fn($line) => $line->isNoProduct();
        $missingProductCount = $lines->filter(fn($line) => empty($line->product_id) && !$isNoProduct($line))->count();
        $missingInventoryProductCount = $lines->filter(fn($line) => $line->inventory_enabled && empty($line->product_id))->count();
        $missingContoCount = app(\App\Services\TenantFeatures::class)->enabled('accounting')
            ? $lines->filter(fn($line) => empty($line->conto_id))->count()
            : 0;
        $missingCodiceIvaCount = app(\App\Services\TenantFeatures::class)->enabled('accounting')
            ? $lines->filter(fn($line) => empty($line->codice_iva_id))->count()
            : 0;
        $suggestedMatchesCount = $lines->filter(fn($line) => ($line->match_strategy ?? null) === \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION)->count();
        $autoMatchedCount = $lines->filter(fn($line) => in_array(($line->match_strategy ?? null), [
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS,
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_SKU,
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_BARCODE,
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS,
        ], true))->count();
        $matchLabels = [
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS => 'Codice fornitore',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_SKU => 'SKU',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_BARCODE => 'Barcode',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS => 'Storico fornitore',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION => 'Suggerimento',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_CONFIRMED => 'Confermato manualmente',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_NEW_PRODUCT => 'Nuovo prodotto',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_UNASSIGNED => 'Rimosso manualmente',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_NONE => 'Da verificare',
        ];
        $matchBadgeClasses = [
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS => 'text-bg-success',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_SKU => 'text-bg-success',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_BARCODE => 'text-bg-success',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS => 'text-bg-primary',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION => 'text-bg-warning',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_CONFIRMED => 'text-bg-info',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_NEW_PRODUCT => 'text-bg-info',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_UNASSIGNED => 'text-bg-secondary',
            \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_NONE => 'text-bg-secondary',
        ];
        $reopenAnalysis = $reopenAnalysis ?? ['can_reopen' => false, 'blockers' => [], 'payments_count' => 0, 'payments_total' => 0.0, 'payment_prima_note_count' => 0, 'movements_count' => 0, 'serials_count' => 0];
        $canReopen = (bool) ($reopenAnalysis['can_reopen'] ?? false);
        $reopenBlockers = $reopenAnalysis['blockers'] ?? [];
        $scadenzePassive = ($invoice->scadenze ?? collect())->sortBy('data_scadenza')->values();
        $scadenza = $scadenzePassive->sortByDesc('id')->first();
        $residuo = $scadenza ? (float)($scadenza->residuo ?? 0) : null;
        $residuoTotale = $scadenzePassive->sum(fn ($item) => (float) ($item->residuo ?? 0));
        $pnRicezione = $invoice->primaNote?->firstWhere('tipo', 'ricezione_fattura_passiva');
        $productsForLine = function ($description) use ($products) {
            $normalize = function ($value) {
                $value = preg_replace('/\s+/u', ' ', trim((string) $value)) ?: '';
                return mb_strtolower($value);
            };

            $lineDescription = $normalize($description);
            if ($lineDescription === '') {
                return $products;
            }

            return $products
                ->map(function ($product) use ($lineDescription, $normalize) {
                    $name = $normalize($product->name);
                    $productDescription = $normalize($product->description);
                    $score = 0.0;

                    if ($name !== '') {
                        similar_text($lineDescription, $name, $score);
                    }
                    if ($productDescription !== '') {
                        similar_text($lineDescription, $productDescription, $descriptionScore);
                        $score = max($score, $descriptionScore);
                    }

                    return ['product' => $product, 'score' => $score];
                })
                ->sortByDesc('score')
                ->pluck('product')
                ->values();
        };
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1><i class="bi bi-file-earmark-text me-2"></i>Fattura ricevuta</h1>
            <div class="text-muted">{{ $invoice->invoice_number ?: ('ID ' . $invoice->id) }} — {{ $invoice->supplier_name ?: 'Fornitore N/D' }}</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('passive-invoices.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Torna alla lista
            </a>
            <a href="{{ route('passive-invoices.download-xml', $invoice) }}" class="btn btn-outline-primary">
                <i class="bi bi-download"></i> Scarica XML
            </a>
        </div>
    </div>

    @php
        $badge = match($invoice->status) {
            'received' => 'bg-warning text-dark',
            'partially_processed' => 'bg-info text-dark',
            'processed' => 'bg-success',
            'archived' => 'bg-secondary',
            default => 'bg-light text-dark'
        };
    @endphp

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Dati principali</span>
                    <span class="badge {{ $badge }}">{{ $statusLabels[$invoice->status ?? ''] ?? 'N/D' }}</span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Numero</div>
                            <div class="fw-semibold">{{ $invoice->invoice_number ?: 'N/D' }}</div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Data</div>
                            <div class="fw-semibold">{{ $invoice->invoice_date?->format('d/m/Y') ?? 'N/D' }}</div>
                        </div>
                        <div class="col-12">
                            <div class="text-muted small">Fornitore</div>
                            <div class="fw-semibold">
                                @if($invoice->supplier)
                                    <a class="text-decoration-none" href="{{ route('suppliers.show', $invoice->supplier) }}">{{ $invoice->supplier_name ?: $invoice->supplier->company_name }}</a>
                                @else
                                    {{ $invoice->supplier_name ?: 'N/D' }}
                                @endif
                            </div>
                            <div class="text-muted">P.IVA: {{ $invoice->supplier_vat ?: 'N/D' }}</div>
                            @if($invoice->supplier_address)
                                <div class="text-muted">{{ $invoice->supplier_address }}</div>
                            @endif
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted small">Imponibile</div>
                            <div class="fw-semibold">€ {{ number_format((float)$invoice->subtotal, 2, ',', '.') }}</div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted small">IVA</div>
                            <div class="fw-semibold">€ {{ number_format((float)$invoice->vat_amount, 2, ',', '.') }}</div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted small">Totale</div>
                            <div class="fw-semibold">€ {{ number_format((float)$invoice->total, 2, ',', '.') }}</div>
                        </div>
                    </div>

                    @if($invoice->notes)
                        <hr>
                        <div>
                            <div class="text-muted small">Note</div>
                            <div>{{ $invoice->notes }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Azioni</div>
                <div class="card-body d-grid" style="gap: .5rem;">
                    <div class="alert alert-light border mb-0 py-2 px-3 small">
                        Workflow normale: <strong>RICEVUTA</strong> all'import, <strong>PARZIALMENTE PROCESSATA</strong> finché restano righe da gestire, <strong>PROCESSATA</strong> quando tutte le righe sono complete, <strong>ARCHIVIATA</strong> a saldo completo.
                    </div>

                        <a href="{{ route('passive-invoices.unmatched-products', ['supplier_id' => $invoice->supplier_id]) }}" class="btn btn-outline-warning">
                            <i class="bi bi-link-45deg"></i> Rivedi prodotti non agganciati del fornitore
                        </a>

                    @if(in_array($invoice->status, ['received', 'partially_processed'], true))
                        <form method="POST" action="{{ route('passive-invoices.process', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-success" onclick="return confirm('Aggiornare magazzino e stato in base alle righe gestite?')">
                                <i class="bi bi-arrow-repeat"></i> Aggiorna stato
                            </button>
                        </form>
                    @endif

                    @if($invoice->status === 'processed')
                        <form method="POST" action="{{ route('passive-invoices.archive', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-dark" onclick="return confirm('Forzare l\'archiviazione di questa fattura? Usare solo se la chiusura automatica non e disponibile.')">
                                <i class="bi bi-archive"></i> Forza archivia
                            </button>
                        </form>
                    @endif

                    @if($canReopen)
                        @if(($reopenAnalysis['payments_count'] ?? 0) > 0)
                            <div class="alert alert-warning mb-0 py-2 px-3 small">
                                Lo storno completo eliminerà {{ $reopenAnalysis['payments_count'] }} pagamenti per € {{ number_format((float) ($reopenAnalysis['payments_total'] ?? 0), 2, ',', '.') }} e {{ $reopenAnalysis['payment_prima_note_count'] ?? 0 }} prime note di pagamento.
                            </div>
                        @endif
                        <form method="POST" action="{{ route('passive-invoices.reopen', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-warning" onclick="return confirm('Riportare la fattura a RICEVUTA e annullare magazzino, scadenze, pagamenti e classificazioni?')">
                                <i class="bi bi-arrow-counterclockwise"></i> Storna e riapri
                            </button>
                        </form>
                    @elseif($invoice->canBeReopened())
                        <div class="alert alert-warning mb-0 py-2 px-3 small">
                            <div class="fw-semibold mb-1">Storno momentaneamente bloccato</div>
                            <ul class="mb-0 ps-3">
                                @foreach($reopenBlockers as $blocker)
                                    <li>{{ $blocker }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <a href="{{ route('passive-invoices.index', ['status' => $invoice->status]) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-funnel"></i> Vedi stesso stato
                    </a>
                </div>
            </div>

            @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">Contabilità</div>
                    <div class="card-body">
                        <div class="mb-2">
                            <div class="text-muted small">Prima nota (ricezione)</div>
                            @if($pnRicezione)
                                <a class="text-decoration-none fw-semibold" href="{{ route('accounting.prima-nota.show', $pnRicezione) }}">
                                    #{{ $pnRicezione->id }} · {{ $pnRicezione->data_registrazione?->format('d/m/Y') ?? 'N/D' }}
                                </a>
                            @else
                                <div class="text-muted">Non ancora registrata</div>
                            @endif
                        </div>

                        <div class="mb-3">
                            <div class="text-muted small">Scadenza</div>
                            @if($scadenza)
                                <div class="fw-semibold">
                                    {{ $scadenza->data_scadenza?->format('d/m/Y') ?? 'N/D' }} ·
                                    Residuo: € {{ number_format((float)($residuo ?? 0), 2, ',', '.') }}
                                </div>
                                <div class="text-muted small">Stato: {{ strtoupper($scadenza->stato ?? 'N/D') }}</div>
                            @else
                                <div class="text-muted">Nessuna scadenza</div>
                            @endif
                        </div>

                        <div class="mb-3">
                            <div class="text-muted small">Residuo totale fattura</div>
                            <div class="fw-semibold">€ {{ number_format((float) $residuoTotale, 2, ',', '.') }}</div>
                            <div class="text-muted small">Archiviazione automatica quando il residuo arriva a zero.</div>
                        </div>

                        <div class="d-flex" style="gap: .5rem; flex-wrap: wrap;">
                            <a href="{{ route('accounting.prima-nota.index', ['search' => $invoice->invoice_number ?: $invoice->supplier_name]) }}" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-journal-text"></i> Prima nota
                            </a>
                            <a href="{{ route('accounting.scadenze.index', ['search' => $invoice->invoice_number ?: $invoice->supplier_name]) }}" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-calendar-check"></i> Scadenze
                            </a>
                            <a href="{{ route('accounting.pagamenti.index', ['search' => $invoice->invoice_number ?: $invoice->supplier_name]) }}" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-cash-coin"></i> Pagamenti
                            </a>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">Scadenze e pagamenti</div>
                    <div class="card-body">
                        @if($scadenzePassive->isEmpty())
                            <div class="text-muted">Nessuna scadenza generata per questa fattura passiva.</div>
                        @else
                            <div class="d-grid" style="gap: .75rem;">
                                @foreach($scadenzePassive as $item)
                                    @php
                                        $itemResiduo = (float) $item->residuo;
                                        $itemBadge = match($item->stato) {
                                            'paid' => 'bg-success',
                                            'partial' => 'bg-warning text-dark',
                                            'open' => 'bg-secondary',
                                            default => 'bg-light text-dark'
                                        };
                                    @endphp
                                    <div class="border rounded-3 p-3">
                                        <div class="d-flex justify-content-between align-items-start mb-2" style="gap: .75rem;">
                                            <div>
                                                <div class="fw-semibold">{{ $item->data_scadenza?->format('d/m/Y') ?? 'N/D' }}</div>
                                                <div class="text-muted small">{{ $item->descrizione ?: 'Scadenza fattura passiva' }}</div>
                                            </div>
                                            <span class="badge {{ $itemBadge }}">{{ strtoupper((string) $item->stato) }}</span>
                                        </div>

                                        <div class="row g-2 small mb-2">
                                            <div class="col-4">
                                                <div class="text-muted">Importo</div>
                                                <div class="fw-semibold">€ {{ number_format((float) $item->importo, 2, ',', '.') }}</div>
                                            </div>
                                            <div class="col-4">
                                                <div class="text-muted">Pagato</div>
                                                <div class="fw-semibold">€ {{ number_format((float) $item->importo_pagato, 2, ',', '.') }}</div>
                                            </div>
                                            <div class="col-4">
                                                <div class="text-muted">Residuo</div>
                                                <div class="fw-semibold">€ {{ number_format($itemResiduo, 2, ',', '.') }}</div>
                                            </div>
                                        </div>

                                        @if($item->stato !== 'paid' && $itemResiduo > 0)
                                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#supplierPayModal{{ $item->id }}">
                                                <i class="bi bi-cash-coin"></i> Registra pagamento
                                            </button>

                                            <div class="modal fade" id="supplierPayModal{{ $item->id }}" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Registra pagamento fornitore</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST" action="{{ route('accounting.scadenze.pay', $item) }}">
                                                            @csrf
                                                            <div class="modal-body">
                                                                <div class="mb-3">
                                                                    <div class="text-muted small">Fattura</div>
                                                                    <div class="fw-semibold">{{ $invoice->invoice_number ?: ('#'.$invoice->id) }} · {{ $invoice->supplier_name ?? '—' }}</div>
                                                                    <div class="text-muted small">Scadenza {{ $item->data_scadenza?->format('d/m/Y') ?? '-' }} · Residuo € {{ number_format($itemResiduo, 2, ',', '.') }}</div>
                                                                </div>

                                                                <div class="row g-2">
                                                                    <div class="col-12 col-md-6">
                                                                        <label class="form-label">Data pagamento</label>
                                                                        <input type="date" name="data_pagamento" class="form-control" value="{{ now()->toDateString() }}">
                                                                    </div>
                                                                    <div class="col-12 col-md-6">
                                                                        <label class="form-label">Importo</label>
                                                                        <input type="number" step="0.01" min="0.01" max="{{ number_format($itemResiduo, 2, '.', '') }}" name="amount" class="form-control" value="{{ number_format($itemResiduo, 2, '.', '') }}" required>
                                                                    </div>
                                                                    <div class="col-12 col-md-6">
                                                                        <label class="form-label">Metodo</label>
                                                                        <select name="metodo" class="form-select" required>
                                                                            <option value="" selected disabled>Seleziona il metodo...</option>
                                                                            <option value="bonifico">Bonifico</option>
                                                                            <option value="contanti">Contanti</option>
                                                                            <option value="carta">Carta</option>
                                                                            <option value="assegno">Assegno</option>
                                                                            <option value="sdd_rid">SDD / RID</option>
                                                                            <option value="altro">Altro</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-12 col-md-6">
                                                                        <label class="form-label">Strumento</label>
                                                                        <select name="strumento_conto_id" class="form-select js-payment-account-select" required>
                                                                            <option value="">Cerca banca, cassa o altro mastrino...</option>
                                                                            @foreach($conti as $conto)
                                                                                <option value="{{ $conto->id }}" data-hint="{{ $conto->select_hint }}">
                                                                                    {{ $conto->select_label }}
                                                                                </option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-12">
                                                                        <label class="form-label">Riferimento</label>
                                                                        <input type="text" name="riferimento" class="form-control" placeholder="CRO / TRN / nota...">
                                                                    </div>
                                                                    <div class="col-12">
                                                                        <label class="form-label">Note</label>
                                                                        <textarea name="note" class="form-control" rows="2"></textarea>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annulla</button>
                                                                <button type="submit" class="btn btn-primary" onclick="return confirm('Registrare il pagamento?')">
                                                                    <i class="bi bi-check2"></i> Conferma
                                                                </button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        @else
                                            <div class="text-success small fw-semibold">Scadenza già chiusa.</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endif

        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <div class="fw-semibold">Righe fattura</div>
                <div class="text-muted small">Modalità ibrida: vista tabellare veloce oppure compilazione guidata riga per riga.</div>
            </div>
            <div class="d-flex" style="gap: .5rem; flex-wrap: wrap;">
                <div class="btn-group" role="group" aria-label="Modalita righe fattura">
                    <button type="button" class="btn btn-sm btn-primary js-lines-mode-toggle" data-mode="table">Tabella</button>
                    <button type="button" class="btn btn-sm btn-outline-primary js-lines-mode-toggle" data-mode="wizard">Guidata</button>
                </div>
                <form method="POST" action="{{ route('passive-invoices.lines.sync', $invoice) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary" onclick="return confirm('Risincronizzare le righe da XML? Le righe in modalità manuale non verranno sovrascritte nelle classificazioni.')">
                        <i class="bi bi-arrow-repeat"></i> Sincronizza da XML
                    </button>
                </form>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-6 col-lg-3">
                    <div class="border rounded-3 p-2 h-100 bg-light-subtle">
                        <div class="text-muted small">Righe</div>
                        <div class="fw-semibold fs-5">{{ $lineCount }}</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded-3 p-2 h-100 bg-light-subtle">
                        <div class="text-muted small">Carichi magazzino</div>
                        <div class="fw-semibold fs-5">{{ $inventoryLinesCount }}</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded-3 p-2 h-100 bg-light-subtle">
                        <div class="text-muted small">Override manuali</div>
                        <div class="fw-semibold fs-5">{{ $manualLinesCount }}</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded-3 p-2 h-100 {{ ($missingProductCount + $missingInventoryProductCount + $missingContoCount + $missingCodiceIvaCount) > 0 ? 'bg-warning-subtle border-warning' : 'bg-success-subtle border-success' }}">
                        <div class="text-muted small">Anomalie da verificare</div>
                        <div class="fw-semibold fs-5 js-live-total-issues">{{ $missingProductCount + $missingInventoryProductCount + $missingContoCount + $missingCodiceIvaCount }}</div>
                    </div>
                </div>
            </div>

            <div class="alert alert-light border d-flex justify-content-between align-items-start flex-wrap" style="gap: .75rem;">
                <div>
                    <div class="fw-semibold mb-1">Aggancio prodotto guidato</div>
                    <div class="small text-muted">Ordine usato dal sistema: codice fornitore, SKU/barcode, storico del fornitore, poi suggerimento da verificare. Se vedi “Suggerimento”, il prodotto non viene collegato da solo.</div>
                </div>
                <div class="small d-grid text-nowrap" style="gap: .15rem;">
                    <div class="d-flex justify-content-between" style="gap: 1rem;"><span>Agganci automatici</span><strong>{{ $autoMatchedCount }}</strong></div>
                    <div class="d-flex justify-content-between" style="gap: 1rem;"><span>Suggerimenti</span><strong>{{ $suggestedMatchesCount }}</strong></div>
                </div>
            </div>

            @if($lines->isEmpty())
                <div class="text-muted">Nessuna riga salvata. Usa “Sincronizza da XML” per importare il dettaglio linee.</div>
            @else
                <div class="js-lines-mode-panel" data-mode-panel="table">
                    <form method="POST" action="{{ route('passive-invoices.lines.update', $invoice) }}">
                        @csrf
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th style="width: 70px;">#</th>
                                        <th>Descrizione</th>
                                        <th style="width: 90px;">Q.tà</th>
                                        <th style="width: 120px;">Imponibile</th>
                                        <th style="width: 90px;">IVA%</th>
                                        <th style="width: 220px;">Prodotto</th>
                                        <th style="width: 170px;">Magazzino</th>
                                        @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                                            <th style="width: 260px;">Conto (costo)</th>
                                            <th style="width: 260px;">Codice IVA</th>
                                            <th style="width: 130px;">Modalita</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($lines as $line)
                                        @php
                                            $lineWarnings = [];
                                            if (!$line->product_id) {
                                                $lineWarnings[] = 'Prodotto non associato';
                                            }
                                            if ($line->inventory_enabled && !$line->product_id) {
                                                $lineWarnings[] = 'Carico attivo senza prodotto';
                                            }
                                            if (app(\App\Services\TenantFeatures::class)->enabled('accounting') && !$line->conto_id) {
                                                $lineWarnings[] = 'Conto costo mancante';
                                            }
                                            if (app(\App\Services\TenantFeatures::class)->enabled('accounting') && !$line->codice_iva_id) {
                                                $lineWarnings[] = 'Codice IVA mancante';
                                            }
                                        @endphp
                                        <tr>
                                            <td class="text-muted">{{ $line->line_no ?? $line->id }}</td>
                                            <td>
                                                <div class="fw-semibold">{{ $line->descrizione ?: '—' }}</div>
                                                @if($line->product_code)
                                                    <div class="text-muted small">Codice: {{ $line->product_code_type ? $line->product_code_type . ' ' : '' }}{{ $line->product_code }}</div>
                                                @endif
                                                <div class="mt-1 d-flex flex-wrap align-items-center" style="gap: .35rem;">
                                                    <span class="badge {{ $matchBadgeClasses[$line->match_strategy ?? ''] ?? 'text-bg-secondary' }}">
                                                        {{ $matchLabels[$line->match_strategy ?? ''] ?? 'Da verificare' }}
                                                    </span>
                                                    @if($line->match_confidence !== null)
                                                        <span class="badge text-bg-light">{{ number_format((float) $line->match_confidence, 2, ',', '.') }}%</span>
                                                    @endif
                                                </div>
                                                @if(!empty($line->match_explanation))
                                                    <div class="text-muted small mt-1">{{ $line->match_explanation }}</div>
                                                @endif
                                                @if(!empty($lineWarnings))
                                                    <div class="mt-1 d-flex flex-wrap" style="gap: .25rem;">
                                                        @foreach($lineWarnings as $warning)
                                                            <span class="badge text-bg-warning">{{ $warning }}</span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="text-muted">{{ $line->quantita !== null ? rtrim(rtrim(number_format((float)$line->quantita, 3, ',', '.'), '0'), ',') : '—' }}</td>
                                            <td class="fw-semibold">€ {{ number_format((float)$line->imponibile, 2, ',', '.') }}</td>
                                            <td class="text-muted">{{ $line->aliquota_iva !== null ? number_format((float)$line->aliquota_iva, 2, ',', '.') : '—' }}</td>
                                            <td>
                                                <select name="lines[{{ $line->id }}][product_id]" class="form-control js-product-select" data-line-id="{{ $line->id }}" data-ui-context="table">
                                                    <option value="">-- Seleziona un prodotto --</option>
                                                    <option value="__none__" {{ $line->isNoProduct() ? 'selected' : '' }}>— NO PRODOTTO (spesa/accessorio) —</option>
                                                    <option value="__new__">+ Nuovo prodotto (automatico)</option>
                                                    @foreach($productsForLine($line->descrizione) as $p)
                                                        <option value="{{ $p->id }}" {{ (int)$line->product_id === (int)$p->id ? 'selected' : '' }}>
                                                            {{ $p->name }}{{ $p->sku ? ' · ' . $p->sku : '' }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <div class="mt-1 js-new-product-badge" data-line-id="{{ $line->id }}" data-ui-context="table" style="display:none;">
                                                    <span class="badge bg-warning text-dark">NUOVO</span>
                                                    <span class="text-muted small">Verrà creato un prodotto e caricato a magazzino</span>
                                                </div>
                                                <div class="mt-1 js-new-product-wrap" data-line-id="{{ $line->id }}" data-ui-context="table" style="display:none;">
                                                    <input type="text" class="form-control form-control-sm js-new-product-name" name="lines[{{ $line->id }}][new_product_name]" value="" placeholder="Nome nuovo prodotto">
                                                </div>
                                                @if(($line->match_strategy ?? null) === \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION)
                                                    <div class="form-text text-warning">Suggerimento disponibile: conferma il prodotto corretto prima di salvare.</div>
                                                @endif
                                                <div class="form-text">Automatico se il codice coincide. Se scegli “Nuovo prodotto”, puoi inserire il nome.</div>
                                            </td>
                                            <td>
                                                <input type="hidden" name="lines[{{ $line->id }}][inventory_enabled]" value="0">
                                                <div class="form-check form-switch">
                                                    <input
                                                        class="form-check-input"
                                                        type="checkbox"
                                                        role="switch"
                                                        id="inventory-enabled-table-{{ $line->id }}"
                                                        name="lines[{{ $line->id }}][inventory_enabled]"
                                                        value="1"
                                                        {{ $line->inventory_enabled ? 'checked' : '' }}
                                                    >
                                                    <label class="form-check-label" for="inventory-enabled-table-{{ $line->id }}">Carico</label>
                                                </div>
                                                <div class="text-muted small">
                                                    <div class="text-muted">Quantita presa automaticamente dalla fattura</div>
                                                </div>
                                            </td>
                                            @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                                                <td>
                                                    <select name="lines[{{ $line->id }}][conto_id]" class="form-select form-select-sm js-conto-select">
                                                        <option value="">—</option>
                                                        @foreach(($conti ?? collect()) as $c)
                                                            <option value="{{ $c->id }}" {{ (int)$line->conto_id === (int)$c->id ? 'selected' : '' }}>
                                                                {{ $c->select_label ?? ($c->code . ' — ' . $c->name) }}{{ !empty($c->select_hint) ? ' | ' . $c->select_hint : '' }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    <div class="form-text">Selezionabili solo conti finali movimentabili. La ricerca include anche il percorso del conto.</div>
                                                </td>
                                                <td>
                                                    <select name="lines[{{ $line->id }}][codice_iva_id]" class="form-select form-select-sm">
                                                        <option value="">—</option>
                                                        @foreach(($codiciIva ?? collect()) as $codiceIva)
                                                            <option value="{{ $codiceIva->id }}" {{ (int)$line->codice_iva_id === (int)$codiceIva->id ? 'selected' : '' }}>
                                                                {{ $codiceIva->code }} — {{ $codiceIva->description }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    <div class="form-text">Supporta split payment, reverse charge e indetraibilità.</div>
                                                </td>
                                                <td>
                                                    <select name="lines[{{ $line->id }}][accounting_mode]" class="form-select form-select-sm mb-1"
                                                        data-bs-toggle="tooltip" data-bs-placement="left"
                                                        title="Contabilità — Automatica: il sistema può aggiornare automaticamente il conto durante ‘Sincronizza da XML’. Manuale: mantiene il conto scelto da te e non lo sovrascrive.">
                                                        <option value="auto" {{ ($line->accounting_mode ?? 'auto') === 'auto' ? 'selected' : '' }}>Automatica</option>
                                                        <option value="manual" {{ ($line->accounting_mode ?? 'auto') === 'manual' ? 'selected' : '' }}>Manuale</option>
                                                    </select>
                                                    <select name="lines[{{ $line->id }}][inventory_mode]" class="form-select form-select-sm"
                                                        data-bs-toggle="tooltip" data-bs-placement="left"
                                                        title="Magazzino — Automatica: prova ad agganciare prodotto/quantità (se intera) durante ‘Sincronizza da XML’. Manuale: mantiene prodotto, carico e quantità impostati da te.">
                                                        <option value="auto" {{ ($line->inventory_mode ?? 'auto') === 'auto' ? 'selected' : '' }}>Automatica</option>
                                                        <option value="manual" {{ ($line->inventory_mode ?? 'auto') === 'manual' ? 'selected' : '' }}>Manuale</option>
                                                    </select>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <button type="submit" class="btn btn-primary" onclick="return confirm('Salvare le righe e aggiornare il magazzino per quelle abilitate?')">
                            <i class="bi bi-save"></i> Salva righe e aggiorna magazzino
                        </button>
                    </form>
                </div>

                <div class="js-lines-mode-panel d-none" data-mode-panel="wizard">
                    <form method="POST" action="{{ route('passive-invoices.lines.update', $invoice) }}">
                        @csrf
                        <div class="row g-3">
                            <div class="col-12 col-xl-8">
                                @foreach($lines as $index => $line)
                                    @php
                                        $wizardWarnings = [];
                                        if (!$line->product_id) {
                                            $wizardWarnings[] = 'Prodotto da associare';
                                        }
                                        if ($line->inventory_enabled && !$line->product_id) {
                                            $wizardWarnings[] = 'Carico abilitato senza prodotto';
                                        }
                                        if (app(\App\Services\TenantFeatures::class)->enabled('accounting') && !$line->conto_id) {
                                            $wizardWarnings[] = 'Conto costo da impostare';
                                        }
                                        if (app(\App\Services\TenantFeatures::class)->enabled('accounting') && !$line->codice_iva_id) {
                                            $wizardWarnings[] = 'Codice IVA da impostare';
                                        }
                                    @endphp
                                    <div class="card border-0 bg-light-subtle shadow-sm js-wizard-step {{ $index === 0 ? '' : 'd-none' }}" data-step-index="{{ $index }}">
                                        <div class="card-body p-4">
                                            <div class="d-flex justify-content-between align-items-start flex-wrap mb-3" style="gap: .75rem;">
                                                <div>
                                                    <div class="text-muted small">Riga {{ $index + 1 }} di {{ $lineCount }}</div>
                                                    <h5 class="mb-1">{{ $line->descrizione ?: 'Descrizione non disponibile' }}</h5>
                                                    <div class="text-muted small">Linea XML #{{ $line->line_no ?? $line->id }}</div>
                                                </div>
                                                <div class="d-flex flex-wrap justify-content-end" style="gap: .35rem;">
                                                    @if($line->product_id)
                                                        <span class="badge {{ $productMatch['class'] ?? 'text-bg-success' }}">
                                                            <i class="bi bi-{{ $productMatch['icon'] ?? 'check-circle' }} me-1"></i>{{ $productMatch['label'] ?? 'Prodotto associato' }}
                                                        </span>
                                                    @elseif($line->isNoProduct())
                                                        <span class="badge text-bg-secondary"><i class="bi bi-slash-circle me-1"></i>No prodotto</span>
                                                    @else
                                                        <span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle me-1"></i>Prodotto da scegliere</span>
                                                    @endif
                                                    @if($line->inventory_enabled)
                                                        <span class="badge text-bg-success"><i class="bi bi-box-arrow-in-down me-1"></i>Carico pronto{{ $line->inventory_qty ? ': ' . rtrim(rtrim(number_format((float) $line->inventory_qty, 3, ',', '.'), '0'), ',') : '' }}</span>
                                                    @else
                                                        <span class="badge text-bg-secondary"><i class="bi bi-pause-circle me-1"></i>Carico non attivo</span>
                                                    @endif
                                                    <span class="badge text-bg-light">{{ $modeLabels[$line->inventory_mode ?? 'auto'] ?? 'Automatica' }} magazzino</span>
                                                    @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                                                        <span class="badge text-bg-light">{{ $modeLabels[$line->accounting_mode ?? 'auto'] ?? 'Automatica' }} contabilità</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="row g-3 mb-3">
                                                <div class="col-12 col-md-4">
                                                    <div class="wizard-metric">
                                                        <div class="text-muted small">Quantità</div>
                                                        <div class="fw-semibold">{{ $line->quantita !== null ? rtrim(rtrim(number_format((float)$line->quantita, 3, ',', '.'), '0'), ',') : '—' }}</div>
                                                    </div>
                                                </div>
                                                <div class="col-12 col-md-4">
                                                    <div class="wizard-metric">
                                                        <div class="text-muted small">Imponibile</div>
                                                        <div class="fw-semibold">€ {{ number_format((float)$line->imponibile, 2, ',', '.') }}</div>
                                                    </div>
                                                </div>
                                                <div class="col-12 col-md-4">
                                                    <div class="wizard-metric">
                                                        <div class="text-muted small">IVA</div>
                                                        <div class="fw-semibold">{{ $line->aliquota_iva !== null ? number_format((float)$line->aliquota_iva, 2, ',', '.') . '%' : '—' }}</div>
                                                    </div>
                                                </div>
                                            </div>

                                            @if($line->product_code)
                                                <div class="alert alert-secondary py-2 px-3 small mb-3">
                                                    <strong>Codice articolo XML:</strong> {{ $line->product_code_type ? $line->product_code_type . ' ' : '' }}{{ $line->product_code }}
                                                </div>
                                            @endif

                                            <div class="alert {{ ($line->match_strategy ?? null) === \App\Models\ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION ? 'alert-warning' : 'alert-light border' }} py-2 px-3 small mb-3">
                                                <div class="d-flex flex-wrap align-items-center" style="gap: .35rem;">
                                                    <span class="badge {{ $matchBadgeClasses[$line->match_strategy ?? ''] ?? 'text-bg-secondary' }}">
                                                        {{ $matchLabels[$line->match_strategy ?? ''] ?? 'Da verificare' }}
                                                    </span>
                                                    @if($line->match_confidence !== null)
                                                        <span class="badge text-bg-light">{{ number_format((float) $line->match_confidence, 2, ',', '.') }}%</span>
                                                    @endif
                                                </div>
                                                @if(!empty($line->match_explanation))
                                                    <div class="mt-1">{{ $line->match_explanation }}</div>
                                                @endif
                                            </div>

                                            <div class="alert alert-warning py-2 px-3 mb-3 js-step-warning-box {{ empty($wizardWarnings) ? 'd-none' : '' }}" data-line-id="{{ $line->id }}">
                                                    <div class="fw-semibold small text-uppercase mb-1">Da verificare</div>
                                                    <div class="d-flex flex-wrap js-step-warning-list" style="gap: .35rem;">
                                                        @foreach($wizardWarnings as $warning)
                                                            <span class="badge text-bg-warning">{{ $warning }}</span>
                                                        @endforeach
                                                    </div>
                                            </div>

                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <label class="form-label">Prodotto</label>
                                                        <select name="lines[{{ $line->id }}][product_id]" class="form-control js-product-select js-line-product" data-line-id="{{ $line->id }}" data-ui-context="wizard">
                                                        <option value="">-- Seleziona un prodotto --</option>
                                                        <option value="__none__" {{ $line->isNoProduct() ? 'selected' : '' }}>— NO PRODOTTO (spesa/accessorio) —</option>
                                                        <option value="__new__">+ Nuovo prodotto (automatico)</option>
                                                        @foreach($productsForLine($line->descrizione) as $p)
                                                            <option value="{{ $p->id }}" {{ (int)$line->product_id === (int)$p->id ? 'selected' : '' }}>
                                                                {{ $p->name }}{{ $p->sku ? ' · ' . $p->sku : '' }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    <div class="mt-1 js-new-product-badge" data-line-id="{{ $line->id }}" data-ui-context="wizard" style="display:none;">
                                                        <span class="badge bg-warning text-dark">NUOVO</span>
                                                        <span class="text-muted small">Il prodotto verrà creato al salvataggio.</span>
                                                    </div>
                                                    <div class="mt-1 js-new-product-wrap" data-line-id="{{ $line->id }}" data-ui-context="wizard" style="display:none;">
                                                        <input type="text" class="form-control form-control-sm js-new-product-name" name="lines[{{ $line->id }}][new_product_name]" value="" placeholder="Nome nuovo prodotto">
                                                    </div>
                                                </div>

                                                <div class="col-12 col-md-4">
                                                    <label class="form-label">Carico a magazzino</label>
                                                    <input type="hidden" name="lines[{{ $line->id }}][inventory_enabled]" value="0">
                                                    <div class="form-check form-switch mt-1">
                                                        <input
                                                            class="form-check-input js-line-inventory-enabled"
                                                            type="checkbox"
                                                            role="switch"
                                                            id="inventory-enabled-wizard-{{ $line->id }}"
                                                            name="lines[{{ $line->id }}][inventory_enabled]"
                                                            value="1"
                                                            {{ $line->inventory_enabled ? 'checked' : '' }}
                                                        >
                                                        <label class="form-check-label" for="inventory-enabled-wizard-{{ $line->id }}">Abilita carico</label>
                                                    </div>
                                                    <div class="form-text">La quantità viene letta dalla riga XML.</div>
                                                </div>

                                                @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                                                    <div class="col-12 col-md-8">
                                                        <label class="form-label">Conto costo</label>
                                                        <select name="lines[{{ $line->id }}][conto_id]" class="form-select form-select-sm js-conto-select js-line-conto">
                                                            <option value="">—</option>
                                                            @foreach(($conti ?? collect()) as $c)
                                                                <option value="{{ $c->id }}" {{ (int)$line->conto_id === (int)$c->id ? 'selected' : '' }}>
                                                                    {{ $c->select_label ?? ($c->code . ' — ' . $c->name) }}{{ !empty($c->select_hint) ? ' | ' . $c->select_hint : '' }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>

                                                    <div class="col-12 col-md-6">
                                                        <label class="form-label">Codice IVA</label>
                                                        <select name="lines[{{ $line->id }}][codice_iva_id]" class="form-select form-select-sm js-line-codice-iva">
                                                            <option value="">—</option>
                                                            @foreach(($codiciIva ?? collect()) as $codiceIva)
                                                                <option value="{{ $codiceIva->id }}" {{ (int)$line->codice_iva_id === (int)$codiceIva->id ? 'selected' : '' }}>
                                                                    {{ $codiceIva->code }} — {{ $codiceIva->description }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>

                                                    <div class="col-12 col-md-3">
                                                        <label class="form-label">Modalità contabile</label>
                                                        <select name="lines[{{ $line->id }}][accounting_mode]" class="form-select form-select-sm">
                                                            <option value="auto" {{ ($line->accounting_mode ?? 'auto') === 'auto' ? 'selected' : '' }}>Automatica</option>
                                                            <option value="manual" {{ ($line->accounting_mode ?? 'auto') === 'manual' ? 'selected' : '' }}>Manuale</option>
                                                        </select>
                                                    </div>

                                                    <div class="col-12 col-md-3">
                                                        <label class="form-label">Modalità magazzino</label>
                                                        <select name="lines[{{ $line->id }}][inventory_mode]" class="form-select form-select-sm">
                                                            <option value="auto" {{ ($line->inventory_mode ?? 'auto') === 'auto' ? 'selected' : '' }}>Automatica</option>
                                                            <option value="manual" {{ ($line->inventory_mode ?? 'auto') === 'manual' ? 'selected' : '' }}>Manuale</option>
                                                        </select>
                                                    </div>
                                                @else
                                                    <input type="hidden" name="lines[{{ $line->id }}][inventory_mode]" value="{{ $line->inventory_mode ?? 'auto' }}">
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="col-12 col-xl-4">
                                    <div class="card shadow-sm border-0 sticky-xl-top" style="top: 1rem;">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <div>
                                                <div class="text-muted small">Avanzamento</div>
                                                <div class="fw-semibold"><span class="js-wizard-current-step">1</span> / {{ $lineCount }}</div>
                                            </div>
                                            <div class="text-end">
                                                <div class="text-muted small">Totale documento</div>
                                                <div class="fw-semibold">€ {{ number_format((float)$invoice->total, 2, ',', '.') }}</div>
                                            </div>
                                        </div>

                                        <div class="progress mb-3" role="progressbar" aria-label="Avanzamento righe" aria-valuemin="1" aria-valuemax="{{ max($lineCount, 1) }}">
                                            <div class="progress-bar js-wizard-progress" style="width: {{ $lineCount > 0 ? round((1 / $lineCount) * 100, 2) : 0 }}%"></div>
                                        </div>

                                        <div class="d-flex mb-4" style="gap: .5rem;">
                                            <button type="button" class="btn btn-outline-secondary flex-fill js-wizard-prev" {{ $lineCount <= 1 ? 'disabled' : '' }}>
                                                <i class="bi bi-arrow-left"></i> Precedente
                                            </button>
                                            <button type="button" class="btn btn-outline-primary flex-fill js-wizard-next" {{ $lineCount <= 1 ? 'disabled' : '' }}>
                                                Successiva <i class="bi bi-arrow-right"></i>
                                            </button>
                                        </div>

                                        <div class="mb-4">
                                            <div class="text-muted small mb-2">Riepilogo finale</div>
                                            <div class="small d-grid" style="gap: .5rem;">
                                                <div class="d-flex justify-content-between"><span>Righe totali</span><strong>{{ $lineCount }}</strong></div>
                                                <div class="d-flex justify-content-between"><span>Prodotti mancanti</span><strong class="js-live-missing-product">{{ $missingProductCount }}</strong></div>
                                                <div class="d-flex justify-content-between"><span>Carichi da eseguire</span><strong class="js-live-inventory-lines">{{ $inventoryLinesCount }}</strong></div>
                                                @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                                                    <div class="d-flex justify-content-between"><span>Conti mancanti</span><strong class="js-live-missing-conto">{{ $missingContoCount }}</strong></div>
                                                    <div class="d-flex justify-content-between"><span>Codici IVA mancanti</span><strong class="js-live-missing-codice-iva">{{ $missingCodiceIvaCount }}</strong></div>
                                                @endif
                                                <div class="d-flex justify-content-between"><span>Alert totali</span><strong class="js-live-total-issues">{{ $missingProductCount + $missingInventoryProductCount + $missingContoCount + $missingCodiceIvaCount }}</strong></div>
                                            </div>
                                        </div>

                                        <div class="mb-4">
                                            <div class="text-muted small mb-2">Righe da controllare</div>
                                            <div class="d-flex flex-column" style="gap: .5rem;">
                                                @foreach($lines as $index => $line)
                                                    @php
                                                        $lineIssueCount = 0;
                                                        if (!$line->product_id && !$isNoProduct($line)) {
                                                            $lineIssueCount++;
                                                        }
                                                        if ($line->inventory_enabled && !$line->product_id) {
                                                            $lineIssueCount++;
                                                        }
                                                        if (app(\App\Services\TenantFeatures::class)->enabled('accounting') && !$line->conto_id) {
                                                            $lineIssueCount++;
                                                        }
                                                        if (app(\App\Services\TenantFeatures::class)->enabled('accounting') && !$line->codice_iva_id) {
                                                            $lineIssueCount++;
                                                        }
                                                    @endphp
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm {{ $lineIssueCount > 0 ? 'btn-outline-warning' : 'btn-outline-success' }} text-start js-wizard-jump"
                                                        data-step-target="{{ $index }}"
                                                        data-line-id="{{ $line->id }}"
                                                    >
                                                        Riga {{ $index + 1 }} · {{ $line->line_no ?? $line->id }}
                                                        <span class="float-end js-wizard-issue-count">{{ $lineIssueCount > 0 ? $lineIssueCount . ' alert' : 'ok' }}</span>
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>

                                        <button type="submit" class="btn btn-primary w-100" onclick="return confirm('Salvare le righe e aggiornare il magazzino per quelle abilitate?')">
                                            <i class="bi bi-save"></i> Salva righe e aggiorna magazzino
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">Allegati (da XML)</div>
        <div class="card-body">
            @if(!empty($attachments))
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th style="width: 140px;">Formato</th>
                                <th>Descrizione</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($attachments as $a)
                                <tr>
                                    <td>{{ $a['nome_attacco'] ?? 'N/D' }}</td>
                                    <td>{{ $a['formato_attacco'] ?? 'N/D' }}</td>
                                    <td>{{ $a['descrizione_attacco'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-muted">Nessun allegato rilevato nel file XML.</div>
            @endif
        </div>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="card-header bg-white fw-semibold">Notifiche FatturaPA (Pool)</div>
        <div class="card-body">
            @php($notifications = $notifications ?? [])

            @if(empty($notifications) || (is_countable($notifications) && count($notifications) === 0))
                <div class="text-muted">Nessuna notifica collegata a questa fattura ricevuta.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th style="width: 170px;">Quando</th>
                                <th style="width: 180px;">Tipo</th>
                                <th>ID</th>
                                <th>File</th>
                                <th>Descrizione</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($notifications as $n)
                                <tr>
                                    <td>{{ optional($n->received_at)->format('d/m/Y H:i') ?? 'N/D' }}</td>
                                    <td><span class="badge bg-light text-dark">{{ $n->notification_type }}</span></td>
                                    <td class="text-muted">{{ $n->fatturapa_notification_id }}</td>
                                    <td class="text-muted">{{ $n->file_name ?? '—' }}</td>
                                    <td>{{ $n->description ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="card-header bg-white fw-semibold">Numeri di serie (carico da fattura ricevuta)</div>
        <div class="card-body">
            <form method="POST" action="{{ route('passive-invoices.serials.store', $invoice) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-4">
                    <label class="form-label mb-0">Prodotto</label>
                    <select name="product_id" class="form-select" required>
                        <option value="" disabled selected>Seleziona...</option>
                        @foreach(($serialProducts ?? collect()) as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}{{ $p->sku ? ' — ' . $p->sku : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label mb-0">Numero di serie (uno per riga)</label>
                    <textarea name="serial_numbers" class="form-control" rows="3" placeholder="SN001\nSN002\nSN003" required></textarea>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Aggiungi
                    </button>
                </div>
                <div class="col-12">
                    <label class="form-label mb-0">Note (opzionali)</label>
                    <input type="text" name="notes" class="form-control" placeholder="es. lotto/packing list">
                </div>
            </form>

            <div class="table-responsive mt-3">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Prodotto</th>
                            <th style="width: 220px;">Numero di serie</th>
                            <th style="width: 160px;">Stato</th>
                            <th>Note</th>
                            <th style="width: 140px; text-align:right;">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoice->serials as $s)
                            <tr>
                                <td>{{ optional($s->product)->name }}</td>
                                <td>{{ $s->serial_number }}</td>
                                <td>{{ $s->status }}</td>
                                <td>{{ $s->notes }}</td>
                                <td style="text-align:right;">
                                    <form method="POST" action="{{ route('passive-invoices.serials.destroy', [$invoice, $s]) }}" class="d-inline" onsubmit="return confirm('Scollegare questo serial dalla fattura ricevuta?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Scollega</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-muted">Nessun numero di serie collegato a questa fattura ricevuta.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<!-- Tom Select for searchable select (prevent creating new options) -->
<link href="https://cdn.jsdelivr.net/npm/tom-select/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>

<script>
    (function () {
        function wizardWarningsForStep(step) {
            var warnings = [];
            var productSelect = step.querySelector('.js-line-product');
            var inventoryEnabled = step.querySelector('.js-line-inventory-enabled');
            var contoSelect = step.querySelector('.js-line-conto');
            var codiceIvaSelect = step.querySelector('.js-line-codice-iva');

            var productValue = productSelect ? (productSelect.value || '') : '';
            var hasProduct = productValue !== '' && productValue !== '__new__';
            var isNewProduct = productValue === '__new__';
            var isNoProduct = productValue === '__none__';
            var inventoryChecked = inventoryEnabled ? inventoryEnabled.checked : false;

            if (!hasProduct && !isNewProduct && !isNoProduct) {
                warnings.push('Prodotto da associare');
            }

            if (inventoryChecked && !hasProduct && !isNewProduct) {
                warnings.push('Carico abilitato senza prodotto');
            }

            if (contoSelect && !contoSelect.value) {
                warnings.push('Conto costo da impostare');
            }

            if (codiceIvaSelect && !codiceIvaSelect.value) {
                warnings.push('Codice IVA da impostare');
            }

            return warnings;
        }

        function updateRow(lineId, selectedValue, context) {
            var isNew = selectedValue === '__new__';

            document.querySelectorAll('.js-new-product-wrap[data-line-id="' + lineId + '"][data-ui-context="' + context + '"]').forEach(function (wrap) {
                var input = wrap.querySelector('.js-new-product-name');
                wrap.style.display = isNew ? '' : 'none';
                if (input) {
                    input.disabled = !isNew;
                    if (!isNew) {
                        input.value = '';
                    }
                }
            });

            document.querySelectorAll('.js-new-product-badge[data-line-id="' + lineId + '"][data-ui-context="' + context + '"]').forEach(function (badge) {
                badge.style.display = isNew ? '' : 'none';
            });
        }

        function refreshWizardIndicators() {
            var steps = Array.prototype.slice.call(document.querySelectorAll('.js-wizard-step'));
            if (!steps.length) {
                return;
            }

            var missingProduct = 0;
            var inventoryLines = 0;
            var missingConto = 0;
            var missingCodiceIva = 0;
            var totalIssues = 0;

            steps.forEach(function (step) {
                var warnings = wizardWarningsForStep(step);
                var lineId = step.getAttribute('data-line-id') || step.getAttribute('data-step-index');
                var productSelect = step.querySelector('.js-line-product');
                var inventoryEnabled = step.querySelector('.js-line-inventory-enabled');
                var contoSelect = step.querySelector('.js-line-conto');
                var codiceIvaSelect = step.querySelector('.js-line-codice-iva');
                var warningBox = step.querySelector('.js-step-warning-box');
                var warningList = step.querySelector('.js-step-warning-list');
                var jumpButton = document.querySelector('.js-wizard-jump[data-line-id="' + lineId + '"]');
                var productValue = productSelect ? (productSelect.value || '') : '';
                var hasProduct = productValue !== '' && productValue !== '__new__';
                var isNewProduct = productValue === '__new__';
                var isNoProduct = productValue === '__none__';

                if (!hasProduct && !isNewProduct && !isNoProduct) {
                    missingProduct++;
                }

                if (inventoryEnabled && inventoryEnabled.checked) {
                    inventoryLines++;
                }

                if (contoSelect && !contoSelect.value) {
                    missingConto++;
                }

                if (codiceIvaSelect && !codiceIvaSelect.value) {
                    missingCodiceIva++;
                }

                totalIssues += warnings.length;

                if (warningBox) {
                    warningBox.classList.toggle('d-none', warnings.length === 0);
                }

                if (warningList) {
                    warningList.innerHTML = warnings.map(function (warning) {
                        return '<span class="badge text-bg-warning">' + warning + '</span>';
                    }).join('');
                }

                if (jumpButton) {
                    jumpButton.classList.toggle('btn-outline-warning', warnings.length > 0);
                    jumpButton.classList.toggle('btn-outline-success', warnings.length === 0);

                    var countTarget = jumpButton.querySelector('.js-wizard-issue-count');
                    if (countTarget) {
                        countTarget.textContent = warnings.length > 0 ? (warnings.length + ' alert') : 'ok';
                    }
                }
            });

            document.querySelectorAll('.js-live-missing-product').forEach(function (node) {
                node.textContent = String(missingProduct);
            });
            document.querySelectorAll('.js-live-inventory-lines').forEach(function (node) {
                node.textContent = String(inventoryLines);
            });
            document.querySelectorAll('.js-live-missing-conto').forEach(function (node) {
                node.textContent = String(missingConto);
            });
            document.querySelectorAll('.js-live-missing-codice-iva').forEach(function (node) {
                node.textContent = String(missingCodiceIva);
            });
            document.querySelectorAll('.js-live-total-issues').forEach(function (node) {
                node.textContent = String(totalIssues);
            });
        }

        function setLinesMode(mode) {
            document.querySelectorAll('.js-lines-mode-panel').forEach(function (panel) {
                panel.classList.toggle('d-none', panel.getAttribute('data-mode-panel') !== mode);
            });

            document.querySelectorAll('.js-lines-mode-toggle').forEach(function (button) {
                var isActive = button.getAttribute('data-mode') === mode;
                button.classList.toggle('btn-primary', isActive);
                button.classList.toggle('btn-outline-primary', !isActive);
            });
        }

        function initWizard() {
            var steps = Array.prototype.slice.call(document.querySelectorAll('.js-wizard-step'));
            if (!steps.length) {
                return;
            }

            var currentIndex = 0;
            var currentLabel = document.querySelector('.js-wizard-current-step');
            var progress = document.querySelector('.js-wizard-progress');
            var prevButton = document.querySelector('.js-wizard-prev');
            var nextButton = document.querySelector('.js-wizard-next');
            var progressParent = progress ? progress.parentElement : null;

            function renderStep(index) {
                currentIndex = Math.max(0, Math.min(index, steps.length - 1));

                steps.forEach(function (step, stepIndex) {
                    step.classList.toggle('d-none', stepIndex !== currentIndex);
                });

                if (currentLabel) {
                    currentLabel.textContent = String(currentIndex + 1);
                }

                if (progress) {
                    var width = ((currentIndex + 1) / steps.length) * 100;
                    progress.style.width = width + '%';
                }

                if (progressParent) {
                    progressParent.setAttribute('aria-valuenow', String(currentIndex + 1));
                }

                if (prevButton) {
                    prevButton.disabled = currentIndex === 0;
                }

                if (nextButton) {
                    nextButton.disabled = currentIndex === steps.length - 1;
                }
            }

            if (prevButton) {
                prevButton.addEventListener('click', function () {
                    renderStep(currentIndex - 1);
                });
            }

            if (nextButton) {
                nextButton.addEventListener('click', function () {
                    renderStep(currentIndex + 1);
                });
            }

            document.querySelectorAll('.js-wizard-jump').forEach(function (button) {
                button.addEventListener('click', function () {
                    renderStep(Number(button.getAttribute('data-step-target') || 0));
                });
            });

            renderStep(0);
        }

        function init() {
            setLinesMode('table');

            document.querySelectorAll('.js-lines-mode-toggle').forEach(function (button) {
                button.addEventListener('click', function () {
                    setLinesMode(button.getAttribute('data-mode') || 'table');
                });
            });

            // Make product selects searchable (same UX as customer select in orders)
            if (typeof TomSelect !== 'undefined') {
                document.querySelectorAll('.js-product-select').forEach(function (sel) {
                    if (sel.tomselect) {
                        return;
                    }
                    new TomSelect(sel, {
                        create: false,
                        allowEmptyOption: true,
                        maxOptions: 1000,
                        placeholder: '-- Seleziona un prodotto --',
                        dropdownParent: 'body'
                    });
                });

                document.querySelectorAll('.js-conto-select').forEach(function (sel) {
                    if (sel.tomselect) {
                        return;
                    }

                    new TomSelect(sel, {
                        create: false,
                        allowEmptyOption: true,
                        maxOptions: 2000,
                        placeholder: 'Cerca conto finale...',
                        dropdownParent: 'body',
                        render: {
                            option: function (data, escape) {
                                if (!data.value) {
                                    return '<div>' + escape(data.text) + '</div>';
                                }

                                var parts = data.text.split(' | ');
                                var label = parts[0] || '';
                                var hint = parts.slice(1).join(' | ');

                                return '<div>' +
                                    '<div class="fw-semibold">' + escape(label) + '</div>' +
                                    (hint ? '<div class="small text-muted">' + escape(hint) + '</div>' : '') +
                                '</div>';
                            },
                            item: function (data, escape) {
                                if (!data.value) {
                                    return '<div>' + escape(data.text) + '</div>';
                                }

                                var parts = data.text.split(' | ');
                                return '<div>' + escape(parts[0] || data.text) + '</div>';
                            }
                        }
                    });
                });

                document.querySelectorAll('.js-payment-account-select').forEach(function (sel) {
                    if (sel.tomselect) {
                        return;
                    }

                    new TomSelect(sel, {
                        create: false,
                        allowEmptyOption: false,
                        maxOptions: 2000,
                        dropdownParent: 'body',
                        placeholder: 'Cerca banca, cassa o altro mastrino...'
                    });
                });
            }

            var selects = document.querySelectorAll('.js-product-select');
            selects.forEach(function (sel) {
                var lineId = sel.getAttribute('data-line-id');
                var context = sel.getAttribute('data-ui-context') || 'table';
                updateRow(lineId, sel.value, context);

                sel.addEventListener('change', function () {
                    updateRow(lineId, sel.value, context);
                    refreshWizardIndicators();
                });
            });

            document.querySelectorAll('.js-line-inventory-enabled, .js-line-conto, .js-line-codice-iva').forEach(function (field) {
                field.addEventListener('change', refreshWizardIndicators);
            });

            initWizard();
            refreshWizardIndicators();
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    })();
</script>
@endpush

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) {
            return;
        }
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            new bootstrap.Tooltip(el);
        });
    });
</script>
@endsection
