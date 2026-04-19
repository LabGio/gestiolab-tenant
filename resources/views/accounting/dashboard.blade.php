@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-calculator me-2"></i>Contabilità</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.prima-nota.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-journal-text"></i> Prima Nota
            </a>
            <a href="{{ route('accounting.scadenze.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-calendar-check"></i> Scadenze
            </a>
            <a href="{{ route('accounting.piano-dei-conti.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-diagram-3"></i> Piano dei conti
            </a>
            <a href="{{ route('accounting.codici-iva.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-percent"></i> Codici IVA
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Regime contabile</div>
                    <div class="fs-5 fw-semibold text-capitalize">{{ $stats['regime'] ?? 'n/d' }}</div>
                    <div class="text-muted small">(azienda attiva)</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Prima note</div>
                    <div class="fs-5 fw-semibold">{{ $stats['prima_note_count'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Scadenze aperte</div>
                    <div class="fs-5 fw-semibold">{{ $stats['scadenze_open'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Pagamenti mese</div>
                    <div class="fs-5 fw-semibold">{{ $stats['pagamenti_month'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <div class="fw-semibold"><i class="bi bi-journal-text me-2"></i>Ultime prime note</div>
                    <a href="{{ route('accounting.prima-nota.index') }}" class="btn btn-sm btn-outline-primary">Vedi tutte</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 120px;">Data</th>
                                    <th style="width: 210px;">Tipo</th>
                                    <th>Descrizione</th>
                                    <th style="width: 140px;" class="text-end">Totale</th>
                                    <th style="width: 120px;" class="text-end">Azioni</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($latestPrimaNote as $pn)
                                    <tr>
                                        <td>{{ $pn->data_registrazione?->format('d/m/Y') ?? 'N/D' }}</td>
                                        <td><span class="badge bg-light text-dark">{{ $pn->tipo }}</span></td>
                                        <td>
                                            <div class="fw-semibold">{{ $pn->descrizione ?? '—' }}</div>
                                            @if($pn->receivedInvoice)
                                                <div class="text-muted small">Fattura: {{ $pn->receivedInvoice->invoice_number ?? ('#'.$pn->receivedInvoice->id) }}</div>
                                            @elseif($pn->invoice)
                                                <div class="text-muted small">Fattura: {{ $pn->invoice->invoice_number ?? ('#'.$pn->invoice->id) }}</div>
                                            @endif
                                        </td>
                                        <td class="text-end">€ {{ number_format((float)($pn->totale ?? 0), 2, ',', '.') }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('accounting.prima-nota.show', $pn) }}" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-4">Nessuna prima nota</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <div class="fw-semibold"><i class="bi bi-calendar-check me-2"></i>Scadenze imminenti</div>
                    <a href="{{ route('accounting.scadenze.index') }}" class="btn btn-sm btn-outline-primary">Vedi tutte</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 120px;">Scadenza</th>
                                    <th>Documento / Controparte</th>
                                    <th style="width: 140px;" class="text-end">Residuo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($latestScadenze as $s)
                                    <tr>
                                        <td>{{ $s->data_scadenza?->format('d/m/Y') ?? 'N/D' }}</td>
                                        <td>
                                            @if($s->receivedInvoice)
                                                <div class="mb-1"><span class="badge bg-secondary">Fornitore</span></div>
                                                <div class="fw-semibold">{{ $s->receivedInvoice->invoice_number ?? ('#'.$s->receivedInvoice->id) }}</div>
                                                <div class="text-muted small">{{ $s->receivedInvoice->supplier_name ?? '—' }}</div>
                                            @elseif($s->invoice)
                                                <div class="mb-1"><span class="badge bg-primary">Cliente</span></div>
                                                <div class="fw-semibold">{{ $s->invoice->invoice_number ?? ('#'.$s->invoice->id) }}</div>
                                                <div class="text-muted small">{{ $s->invoice->customer?->company_name ?? '—' }}</div>
                                            @else
                                                <div class="text-muted">Non collegata</div>
                                            @endif
                                        </td>
                                        <td class="text-end">€ {{ number_format((float)($s->residuo ?? 0), 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted py-4">Nessuna scadenza</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
