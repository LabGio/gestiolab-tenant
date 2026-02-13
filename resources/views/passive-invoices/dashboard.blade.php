@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1><i class="bi bi-box-arrow-in-down me-2"></i>Fatture passive (FatturaPA)</h1>
            <div class="text-muted">Gestione fatture ricevute in arrivo da SDI/FatturaPA</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('passive-invoices.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-list-ul"></i> Lista
            </a>
            <a href="{{ route('passive-invoices.statistics') }}" class="btn btn-outline-secondary">
                <i class="bi bi-bar-chart"></i> Statistiche
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted">Da lavorare</div>
                            <div class="fs-3 fw-bold">{{ $stats['received'] ?? 0 }}</div>
                        </div>
                        <i class="bi bi-hourglass-split fs-1 text-warning"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted">Processate</div>
                            <div class="fs-3 fw-bold">{{ $stats['processed'] ?? 0 }}</div>
                        </div>
                        <i class="bi bi-check2-circle fs-1 text-success"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted">Archiviate</div>
                            <div class="fs-3 fw-bold">{{ $stats['archived'] ?? 0 }}</div>
                        </div>
                        <i class="bi bi-archive fs-1 text-secondary"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted">Totale €</div>
                            <div class="fs-4 fw-bold">{{ number_format((float)($stats['total_amount'] ?? 0), 2, ',', '.') }}</div>
                        </div>
                        <i class="bi bi-cash-coin fs-1 text-primary"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-3">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted">Notifiche Pool (pending)</div>
                            <div class="fs-3 fw-bold">{{ $stats['pool_passive_pending'] ?? 0 }}</div>
                            <div class="text-muted small">solo passive</div>
                            <div class="mt-1">
                                <a class="small text-decoration-none" href="{{ route('notifications.index', ['category' => 'ricezione']) }}">
                                    Apri elenco
                                </a>
                            </div>
                        </div>
                        <i class="bi bi-bell fs-1 text-info"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap" style="gap: .75rem;">
            <form method="POST" action="{{ route('passive-invoices.download-notifications') }}">
                @csrf
                <button type="submit" class="btn btn-primary" onclick="return confirm('Eseguire polling e scaricare tutte le notifiche dal Pool FatturaPA?')">
                    <i class="bi bi-bell"></i> Scarica notifiche (Pool)
                </button>
            </form>

            <form method="POST" action="{{ route('passive-invoices.download-notification-files') }}">
                @csrf
                <button type="submit" class="btn btn-outline-info" onclick="return confirm('Scaricare i file collegati alle notifiche passive usando la URI del Pool? (max 10)')">
                    <i class="bi bi-file-earmark-arrow-down"></i> Scarica file (Pool URI)
                </button>
            </form>

            <form method="POST" action="{{ route('passive-invoices.process-all') }}">
                @csrf
                <button type="submit" class="btn btn-outline-success" onclick="return confirm('Processare tutte le fatture in stato RECEIVED?')">
                    <i class="bi bi-gear"></i> Processa in sospeso
                </button>
            </form>

            <form method="POST" action="{{ route('passive-invoices.archive-all') }}">
                @csrf
                <button type="submit" class="btn btn-outline-secondary" onclick="return confirm('Archiviare le fatture processate (criterio: service->archiveOldReceivedInvoices(0))?')">
                    <i class="bi bi-archive"></i> Archivia processate
                </button>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div class="fw-semibold">Ultime fatture ricevute</div>
            <a href="{{ route('passive-invoices.index') }}" class="btn btn-sm btn-outline-primary">Vedi tutte</a>
        </div>
        <div class="card-body p-0">
            @if(($recentInvoices ?? collect())->count())
                <div class="table-responsive">
                    <table class="table table-striped mb-0 align-middle">
                        <thead>
                            <tr>
                                <th style="width: 140px;">Numero</th>
                                <th>Fornitore</th>
                                <th style="width: 120px;">Data</th>
                                <th style="width: 140px;">Totale</th>
                                <th style="width: 120px;">Stato</th>
                                <th style="width: 260px;" class="text-end">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentInvoices as $invoice)
                                <tr>
                                    <td class="fw-semibold">{{ $invoice->invoice_number ?: ('#' . $invoice->id) }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $invoice->supplier_name ?: 'N/D' }}</div>
                                        <div class="text-muted small">P.IVA: {{ $invoice->supplier_vat ?: 'N/D' }}</div>
                                    </td>
                                    <td>{{ $invoice->invoice_date?->format('d/m/Y') ?? 'N/D' }}</td>
                                    <td>€ {{ number_format((float)$invoice->total, 2, ',', '.') }}</td>
                                    <td>
                                        @php
                                            $badge = match($invoice->status) {
                                                'received' => 'bg-warning text-dark',
                                                'processed' => 'bg-success',
                                                'archived' => 'bg-secondary',
                                                default => 'bg-light text-dark'
                                            };
                                        @endphp
                                        <span class="badge {{ $badge }}">{{ strtoupper($invoice->status ?? 'N/A') }}</span>
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('passive-invoices.show', $invoice) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-eye"></i> Dettaglio
                                        </a>
                                        <a href="{{ route('passive-invoices.download-xml', $invoice) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-download"></i> XML
                                        </a>

                                        @if($invoice->status === 'received')
                                            <form method="POST" action="{{ route('passive-invoices.process', $invoice) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success" onclick="return confirm('Processare questa fattura?')">
                                                    <i class="bi bi-check2"></i> Processa
                                                </button>
                                            </form>
                                        @endif

                                        @if(in_array($invoice->status, ['processed', 'received'], true))
                                            <form method="POST" action="{{ route('passive-invoices.archive', $invoice) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-dark" onclick="return confirm('Archiviare questa fattura?')">
                                                    <i class="bi bi-archive"></i> Archivia
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-4 text-muted">Nessuna fattura ricevuta presente.</div>
            @endif
        </div>
    </div>
</div>
@endsection
