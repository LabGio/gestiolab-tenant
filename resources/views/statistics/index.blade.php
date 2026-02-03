@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between mb-4">
        <h1><i class="bi bi-bar-chart"></i> Statistiche</h1>
    </div>
@php
        $status_it = [
            'draft' => 'Bozza',
            'sent' => 'Inviato',
            'accepted' => 'Accettato',
            'rejected' => 'Rifiutato',
            'converted' => 'Convertito',
            'pending' => 'In attesa',
            'processing' => 'In lavorazione',
            'shipped' => 'Spedito',
            'delivered' => 'Consegnato',
            'new' => 'Nuovo',
            'paid' => 'Pagata',

            // Fatture passive
            'received' => 'Ricevuta',
            'processed' => 'Processata',
            'archived' => 'Archiviata',

        ];


    @endphp
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('statistics.index') }}" class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="from" class="form-label">Da</label>
                    <input type="text" id="from" name="from" value="{{ $fromValue ?? '' }}" class="form-control" />
                </div>
                <div class="col-12 col-md-4">
                    <label for="to" class="form-label">A</label>
                    <input type="text" id="to" name="to" value="{{ $toValue ?? '' }}" class="form-control" />
                </div>
                <div class="col-12 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Applica</button>
                    <a href="{{ route('statistics.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12">
            <h5 class="mb-3">Totali</h5>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted">Clienti</div>
                        <div class="fs-3 fw-semibold">{{ number_format($totals['customers']) }}</div>
                    </div>
                    <i class="bi bi-people fs-1 text-primary"></i>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted">Prodotti</div>
                        <div class="fs-3 fw-semibold">{{ number_format($totals['products']) }}</div>
                    </div>
                    <i class="bi bi-box-seam fs-1 text-primary"></i>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted">Preventivi</div>
                        <div class="fs-3 fw-semibold">{{ number_format($totals['quotes']) }}</div>
                    </div>
                    <i class="bi bi-file-earmark-text fs-1 text-primary"></i>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted">Ordini</div>
                        <div class="fs-3 fw-semibold">{{ number_format($totals['orders']) }}</div>
                    </div>
                    <i class="bi bi-cart-check fs-1 text-primary"></i>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted">DDT</div>
                        <div class="fs-3 fw-semibold">{{ number_format($totals['ddts']) }}</div>
                    </div>
                    <i class="bi bi-truck fs-1 text-primary"></i>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted">Fatture</div>
                        <div class="fs-3 fw-semibold">{{ number_format($totals['invoices']) }}</div>
                    </div>
                    <i class="bi bi-receipt fs-1 text-primary"></i>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted">Fatture passive</div>
                        <div class="fs-3 fw-semibold">{{ number_format($totals['received_invoices'] ?? 0) }}</div>
                    </div>
                    <i class="bi bi-box-arrow-in-down fs-1 text-primary"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <h5 class="mb-3">Periodo ({{ $periodLabel }})</h5>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted">Ordini</div>
                    <div class="fs-3 fw-semibold">{{ number_format($period['orders_count']) }}</div>
                    <div class="mt-2 text-muted">Totale: &euro; {{ number_format($period['orders_total'], 2, ',', '.') }}</div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted">DDT</div>
                    <div class="fs-3 fw-semibold">{{ number_format($period['ddts_count']) }}</div>
                    <div class="mt-2 text-muted">Totale: &euro; {{ number_format($period['ddts_total'], 2, ',', '.') }}</div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted">Fatture</div>
                    <div class="fs-3 fw-semibold">{{ number_format($period['invoices_count']) }}</div>
                    <div class="mt-2 text-muted">Totale: &euro; {{ number_format($period['invoices_total'], 2, ',', '.') }}</div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="text-muted">Fatture passive</div>
                    <div class="fs-3 fw-semibold">{{ number_format($period['received_invoices_count'] ?? 0) }}</div>
                    <div class="mt-2 text-muted">Totale: &euro; {{ number_format($period['received_invoices_total'] ?? 0, 2, ',', '.') }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12">
            <h5 class="mb-3">Andamento per mese (periodo selezionato)</h5>
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Mese</th>
                                    <th class="text-end">Ordini (#)</th>
                                    <th class="text-end">Ordini (&euro;)</th>
                                    <th class="text-end">Fatture (#)</th>
                                    <th class="text-end">Fatture (&euro;)</th>
                                    <th class="text-end">Fatture passive (#)</th>
                                    <th class="text-end">Fatture passive (&euro;)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($monthlySeries as $row)
                                    <tr>
                                        <td>{{ $row['label'] }}</td>
                                        <td class="text-end">{{ number_format($row['orders_count']) }}</td>
                                        <td class="text-end">{{ number_format($row['orders_total'], 2, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format($row['invoices_count']) }}</td>
                                        <td class="text-end">{{ number_format($row['invoices_total'], 2, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format($row['received_invoices_count'] ?? 0) }}</td>
                                        <td class="text-end">{{ number_format($row['received_invoices_total'] ?? 0, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-muted">Nessun dato disponibile.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12 col-lg-6">
            <h5 class="mb-3">Top clienti (periodo selezionato)</h5>
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th class="text-end">Fatture (#)</th>
                                    <th class="text-end">Totale (&euro;)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($topCustomers as $row)
                                    <tr>
                                        <td>{{ $row->company_name }}</td>
                                        <td class="text-end">{{ number_format((int) $row->invoices_count) }}</td>
                                        <td class="text-end">{{ number_format((float) $row->total_sum, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="text-muted">Nessun dato disponibile.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <h5 class="mb-3">Per stato</h5>

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="fw-semibold mb-2">Ordini</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Stato</th>
                                    <th class="text-end">#</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ordersByStatus as $row)
                                    <tr>
                                        <td>{{ $status_it[$row->status] ?? $row->status }}</td>
                                        <td class="text-end">{{ number_format((int) $row->count) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="text-muted">Nessun dato disponibile.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="fw-semibold mb-2">DDT</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Stato</th>
                                    <th class="text-end">#</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ddtsByStatus as $row)
                                    <tr>
                                        <td>{{ $status_it[$row->status] ??  $row->status }}</td>
                                        <td class="text-end">{{ number_format((int) $row->count) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="text-muted">Nessun dato disponibile.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="fw-semibold mb-2">Fatture</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Stato</th>
                                    <th class="text-end">#</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($invoicesByStatus as $row)
                                    <tr>
                                        <td>{{ $status_it[$row->status] ??  $row->status }}</td>
                                        <td class="text-end">{{ number_format((int) $row->count) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="text-muted">Nessun dato disponibile.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="fw-semibold mb-2">Fatture passive</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Stato</th>
                                    <th class="text-end">#</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse(($receivedInvoicesByStatus ?? []) as $row)
                                    <tr>
                                        <td>{{ $status_it[$row->status] ?? $row->status }}</td>
                                        <td class="text-end">{{ number_format((int) $row->count) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="text-muted">Nessun dato disponibile.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="fw-semibold mb-2">Preventivi</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Stato</th>
                                    <th class="text-end">#</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($quotesByStatus as $row)
                                    <tr>
                                        <td>{{ $status_it[$row->status] ??  $row->status }}</td>
                                        <td class="text-end">{{ number_format((int) $row->count) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="text-muted">Nessun dato disponibile.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@include('statistics._form_scripts')
@endsection
