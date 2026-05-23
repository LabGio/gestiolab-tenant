@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $statusLabels = [
            'received' => 'RICEVUTA',
            'processed' => 'PROCESSATA',
            'archived' => 'ARCHIVIATA',
        ];

        $modeLabels = [
            'auto' => 'Automatica',
            'manual' => 'Manuale',
        ];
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
                    @if($invoice->status === 'received')
                        <form method="POST" action="{{ route('passive-invoices.process', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-success" onclick="return confirm('Processare questa fattura?')">
                                <i class="bi bi-check2-circle"></i> Processa
                            </button>
                        </form>
                    @endif

                    @if(in_array($invoice->status, ['processed', 'received'], true))
                        <form method="POST" action="{{ route('passive-invoices.archive', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-dark" onclick="return confirm('Archiviare questa fattura?')">
                                <i class="bi bi-archive"></i> Archivia
                            </button>
                        </form>
                    @endif

                    <a href="{{ route('passive-invoices.index', ['status' => $invoice->status]) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-funnel"></i> Vedi stesso stato
                    </a>
                </div>
            </div>

            @if(config('features.accounting'))
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">Contabilità</div>
                    <div class="card-body">
                        @php
                            $pnRicezione = $invoice->primaNote?->firstWhere('tipo', 'ricezione_fattura_passiva');
                            $scadenza = $invoice->scadenze?->sortByDesc('id')->first();
                            $residuo = $scadenza ? (float)($scadenza->residuo ?? 0) : null;
                        @endphp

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
            @endif

        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Righe fattura (ibrido: automatico + manuale)</span>
            <div class="d-flex" style="gap: .5rem; flex-wrap: wrap;">
                <form method="POST" action="{{ route('passive-invoices.lines.sync', $invoice) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary" onclick="return confirm('Risincronizzare le righe da XML? Le righe in modalità manuale non verranno sovrascritte nelle classificazioni.')">
                        <i class="bi bi-arrow-repeat"></i> Sincronizza da XML
                    </button>
                </form>
            </div>
        </div>
        <div class="card-body">
            @php($lines = ($invoice->lines ?? collect())->filter(fn($l) => abs((float)($l->imponibile ?? 0)) >= 0.00001))

            @if($lines->isEmpty())
                <div class="text-muted">Nessuna riga salvata. Usa “Sincronizza da XML” per importare il dettaglio linee.</div>
            @else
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
                                    @if(config('features.accounting'))
                                        <th style="width: 260px;">Conto (costo)</th>
                                        <th style="width: 260px;">Codice IVA</th>
                                        <th style="width: 130px;">Modalita</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($lines as $line)
                                    <tr>
                                        <td class="text-muted">{{ $line->line_no ?? $line->id }}</td>
                                        <td>
                                            <div class="fw-semibold">{{ $line->descrizione ?: '—' }}</div>
                                            @if($line->product_code)
                                                <div class="text-muted small">Codice: {{ $line->product_code_type ? $line->product_code_type . ' ' : '' }}{{ $line->product_code }}</div>
                                            @endif
                                        </td>
                                        <td class="text-muted">{{ $line->quantita !== null ? rtrim(rtrim(number_format((float)$line->quantita, 3, ',', '.'), '0'), ',') : '—' }}</td>
                                        <td class="fw-semibold">€ {{ number_format((float)$line->imponibile, 2, ',', '.') }}</td>
                                        <td class="text-muted">{{ $line->aliquota_iva !== null ? number_format((float)$line->aliquota_iva, 2, ',', '.') : '—' }}</td>
                                        <td>
                                            <select name="lines[{{ $line->id }}][product_id]" class="form-control js-product-select" data-line-id="{{ $line->id }}">
                                                <option value="">-- Seleziona un prodotto --</option>
                                                <option value="__new__">+ Nuovo prodotto (automatico)</option>
                                                @foreach(($products ?? []) as $p)
                                                    <option value="{{ $p->id }}" {{ (int)$line->product_id === (int)$p->id ? 'selected' : '' }}>
                                                        {{ $p->name }}{{ $p->sku ? ' · ' . $p->sku : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <div class="mt-1 js-new-product-badge" data-line-id="{{ $line->id }}" style="display:none;">
                                                <span class="badge bg-warning text-dark">NUOVO</span>
                                                <span class="text-muted small">Verrà creato un prodotto e caricato a magazzino</span>
                                            </div>
                                            <div class="mt-1 js-new-product-wrap" data-line-id="{{ $line->id }}" style="display:none;">
                                                <input type="text" class="form-control form-control-sm js-new-product-name" name="lines[{{ $line->id }}][new_product_name]" value="" placeholder="Nome nuovo prodotto">
                                            </div>
                                            <div class="form-text">Automatico se il codice coincide. Se scegli “Nuovo prodotto”, puoi inserire il nome.</div>
                                        </td>
                                        <td>
                                            <input type="hidden" name="lines[{{ $line->id }}][inventory_enabled]" value="0">
                                            <div class="form-check form-switch">
                                                <input
                                                    class="form-check-input"
                                                    type="checkbox"
                                                    role="switch"
                                                    id="inventory-enabled-{{ $line->id }}"
                                                    name="lines[{{ $line->id }}][inventory_enabled]"
                                                    value="1"
                                                    {{ $line->inventory_enabled ? 'checked' : '' }}
                                                >
                                                <label class="form-check-label" for="inventory-enabled-{{ $line->id }}">Carico</label>
                                            </div>
                                            <div class="text-muted small">
                                                <div class="text-muted">Quantita presa automaticamente dalla fattura</div>
                                            </div>
                                        </td>
                                        @if(config('features.accounting'))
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
        function updateRow(lineId, selectedValue) {
            var wrap = document.querySelector('.js-new-product-wrap[data-line-id="' + lineId + '"]');
            var badge = document.querySelector('.js-new-product-badge[data-line-id="' + lineId + '"]');
            if (!wrap) return;

            var input = wrap.querySelector('.js-new-product-name');
            var isNew = selectedValue === '__new__';

            if (badge) {
                badge.style.display = isNew ? '' : 'none';
            }
            wrap.style.display = isNew ? '' : 'none';
            if (input) {
                input.disabled = !isNew;
                if (!isNew) {
                    input.value = '';
                }
            }
        }

        function init() {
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
                        placeholder: '-- Seleziona un prodotto --'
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
            }

            var selects = document.querySelectorAll('.js-product-select');
            selects.forEach(function (sel) {
                var lineId = sel.getAttribute('data-line-id');
                updateRow(lineId, sel.value);

                sel.addEventListener('change', function () {
                    updateRow(lineId, sel.value);
                });
            });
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
