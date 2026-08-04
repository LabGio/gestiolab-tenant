@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap" style="gap: .75rem;">
        <div>
            <h1><i class="bi bi-link-45deg me-2"></i>Prodotti Non Agganciati</h1>
            <div class="text-muted">Coda di revisione per le righe di fattura passiva senza un aggancio prodotto affidabile.</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('passive-invoices.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Torna alle fatture
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Righe aperte</div>
                    <div class="fs-4 fw-semibold">{{ $stats['open_rows'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Fornitori coinvolti</div>
                    <div class="fs-4 fw-semibold">{{ $stats['suppliers'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Ricorrenze alte</div>
                    <div class="fs-4 fw-semibold">{{ $stats['high_frequency'] ?? 0 }}</div>
                    <div class="text-muted small">Descrizioni viste almeno 3 volte</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Ignorati</div>
                    <div class="fs-4 fw-semibold">{{ $stats['ignored_rows'] ?? 0 }}</div>
                    <div class="text-muted small">marcati come non prodotto</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Risolti</div>
                    <div class="fs-4 fw-semibold">{{ $stats['resolved_rows'] ?? 0 }}</div>
                    <div class="text-muted small">gia' appresi dal sistema</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('passive-invoices.unmatched-products') }}" class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label">Descrizione</label>
                    <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Cerca descrizione...">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label">Fornitore</label>
                    <select name="supplier_id" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" {{ (string) $supplierId === (string) $supplier->id ? 'selected' : '' }}>
                                {{ $supplier->company_name }}{{ $supplier->vat_number ? ' — ' . $supplier->vat_number : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label">Stato review</label>
                    <select name="status" class="form-select">
                        <option value="open" {{ ($status ?? 'open') === 'open' ? 'selected' : '' }}>Aperti</option>
                        <option value="ignored" {{ ($status ?? 'open') === 'ignored' ? 'selected' : '' }}>Ignorati</option>
                        <option value="resolved" {{ ($status ?? 'open') === 'resolved' ? 'selected' : '' }}>Risolti</option>
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label">Per pagina</label>
                    <select name="per_page" class="form-select" onchange="this.form.submit()">
                        @foreach([15, 25, 50, 100] as $n)
                            <option value="{{ $n }}" {{ (int) request('per_page', 15) === $n ? 'selected' : '' }}>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-12 d-flex" style="gap: .5rem;">
                    <button type="submit" class="btn btn-outline-primary w-100">
                        <i class="bi bi-search"></i> Cerca
                    </button>
                    <a href="{{ route('passive-invoices.unmatched-products') }}" class="btn btn-outline-secondary w-100">
                        <i class="bi bi-x-circle"></i> Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="alert alert-light border mb-3">
        <div class="fw-semibold mb-1">Come usarla</div>
        <div class="small text-muted">Per ogni riga vedi contesto, codice articolo e suggerimenti. Se uno dei candidati e' corretto, confermalo da qui. Se non basta, cerca direttamente in tutto il catalogo senza uscire dalla pagina. Se la riga non va gestita come prodotto, puoi ignorarla senza sporcare la coda.</div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 240px;">Fornitore</th>
                            <th>Descrizione</th>
                            <th style="width: 120px;">Occorrenze</th>
                            <th style="width: 220px;">Ultimo contesto</th>
                            <th style="width: 420px;">Suggerimenti e scelta manuale</th>
                            <th style="width: 180px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            @php
                                $context = $row->review_context ?? [];
                                $invoiceId = $context['received_invoice_id'] ?? null;
                                $invoiceNumber = $context['invoice_number'] ?? null;
                                $productCode = trim((string) ($context['product_code'] ?? ''));
                                $productCodeType = trim((string) ($context['product_code_type'] ?? ''));
                                $suggestions = $row->suggestions ?? collect();
                            @endphp
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        @if($row->supplier)
                                            <a class="text-decoration-none" href="{{ route('suppliers.show', $row->supplier) }}">{{ $row->supplier->company_name }}</a>
                                        @else
                                            Fornitore #{{ $row->supplier_id }}
                                        @endif
                                    </div>
                                    @if($row->supplier?->vat_number)
                                        <div class="text-muted small">{{ $row->supplier->vat_number }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $row->description }}</div>
                                    @if($productCode !== '')
                                        <div class="text-muted small mt-1">Codice XML: {{ $productCodeType !== '' ? $productCodeType . ' ' : '' }}{{ $productCode }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $row->occurrences }}</div>
                                    <div class="text-muted small">da {{ optional($row->first_seen_at)->format('d/m/Y') ?: 'N/D' }}</div>
                                </td>
                                <td>
                                    <div class="small">
                                        <div><strong>Ultima volta:</strong> {{ optional($row->last_seen_at)->format('d/m/Y H:i') ?: 'N/D' }}</div>
                                        @if($invoiceNumber)
                                            <div class="mt-1"><strong>Fattura:</strong> {{ $invoiceNumber }}</div>
                                        @endif
                                        @if(isset($context['suggested_confidence']) && isset($context['suggested_product_name']))
                                            <div class="mt-1 text-muted">Ultimo suggerimento: {{ $context['suggested_product_name'] }} ({{ number_format((float) $context['suggested_confidence'], 2, ',', '.') }}%)</div>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @if($suggestions->isNotEmpty())
                                        <div class="d-grid" style="gap: .5rem;">
                                            @foreach($suggestions as $suggestion)
                                                <form method="POST" action="{{ route('passive-invoices.unmatched-products.resolve', $row) }}" class="border rounded-3 p-2 bg-light-subtle">
                                                    @csrf
                                                    <input type="hidden" name="product_id" value="{{ $suggestion['id'] }}">
                                                    <div class="fw-semibold">{{ $suggestion['name'] }}</div>
                                                    <div class="small text-muted">{{ $suggestion['sku'] ?: 'SKU N/D' }} · {{ number_format((float) $suggestion['confidence'], 2, ',', '.') }}%</div>
                                                    <button type="submit" class="btn btn-sm btn-primary mt-2">Conferma questo prodotto</button>
                                                </form>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="text-muted small mb-2">Nessun candidato rapido disponibile.</div>
                                    @endif

                                    <form method="POST" action="{{ route('passive-invoices.unmatched-products.resolve', $row) }}" class="border rounded-3 p-2 mt-2">
                                        @csrf
                                        <label class="form-label small fw-semibold mb-1">Cerca tutto il catalogo</label>
                                        <select name="product_id" class="form-select form-select-sm js-review-product-select" required>
                                            <option value="">Seleziona un prodotto...</option>
                                            @foreach($products as $product)
                                                <option value="{{ $product->id }}">{{ $product->name }}{{ $product->sku ? ' · ' . $product->sku : '' }}</option>
                                            @endforeach
                                        </select>
                                        <div class="form-text">Usa questa ricerca se il prodotto corretto non compare tra i suggerimenti.</div>
                                        <button type="submit" class="btn btn-sm btn-outline-primary mt-2">Conferma prodotto scelto</button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    @if($invoiceId)
                                        <a href="{{ route('passive-invoices.show', $invoiceId) }}" class="btn btn-sm btn-outline-secondary mb-2">
                                            <i class="bi bi-eye"></i> Apri fattura
                                        </a>
                                    @endif
                                    @if(($row->status ?? 'open') === 'open')
                                        <form method="POST" action="{{ route('passive-invoices.unmatched-products.ignore', $row) }}" class="mb-2" onsubmit="return confirm('Escludere questa riga dalla coda review come non prodotto di magazzino?')">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-dark">
                                                <i class="bi bi-slash-circle"></i> Ignora / non prodotto
                                            </button>
                                        </form>
                                    @endif
                                    <div class="small text-muted">Usa il catalogo completo qui sopra per chiudere i casi rapidi. Apri la fattura solo se vuoi verificare il contesto riga completo.</div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted p-4">Nessun prodotto non agganciato in coda.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">
        {{ $rows->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof TomSelect === 'undefined') {
            return;
        }

        document.querySelectorAll('.js-review-product-select').forEach(function (el) {
            if (el.tomselect) {
                return;
            }

            new TomSelect(el, {
                create: false,
                allowEmptyOption: true,
                maxOptions: 1000,
                placeholder: 'Seleziona un prodotto...'
            });
        });
    });
</script>
@endsection
