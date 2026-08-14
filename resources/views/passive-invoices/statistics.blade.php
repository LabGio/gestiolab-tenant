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
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-bar-chart me-2"></i>Statistiche fatture ricevute</h1>
        <a href="{{ route('passive-invoices.dashboard') }}" class="btn btn-outline-secondary">
            <i class="bi bi-speedometer2"></i> Panoramica
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <div class="row g-3">
                <div class="col-12 col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Righe totali analizzate</div>
                            <div class="fs-4 fw-semibold">{{ $matchSummary['total_lines'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Agganci automatici</div>
                            <div class="fs-4 fw-semibold">{{ $matchSummary['matched_auto'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Suggerimenti da confermare</div>
                            <div class="fs-4 fw-semibold">{{ $matchSummary['suggestions'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Conferme manuali</div>
                            <div class="fs-4 fw-semibold">{{ $matchSummary['manual'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Per fornitore</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Fornitore</th>
                                    <th style="width: 120px;">N. fatture</th>
                                    <th style="width: 160px;">Totale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($bySupplier as $row)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $row->supplier_name ?: 'N/D' }}</div>
                                            <div class="text-muted small">P.IVA: {{ $row->supplier_vat ?: 'N/D' }}</div>
                                        </td>
                                        <td>{{ $row->count }}</td>
                                        <td>€ {{ number_format((float)$row->total_amount, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted p-4">Nessun dato.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Per stato</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Stato</th>
                                    <th style="width: 120px;">N. fatture</th>
                                    <th style="width: 160px;">Totale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($byStatus as $row)
                                    <tr>
                                        <td class="fw-semibold">{{ $statusLabels[$row->status ?? ''] ?? strtoupper((string) $row->status) }}</td>
                                        <td>{{ $row->count }}</td>
                                        <td>€ {{ number_format((float)$row->total_amount, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted p-4">Nessun dato.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Agganci per strategia</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Strategia</th>
                                    <th style="width: 120px;">Righe</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($matchByStrategy as $row)
                                    <tr>
                                        <td class="fw-semibold">{{ $row->strategy }}</td>
                                        <td>{{ $row->count }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="text-center text-muted p-4">Nessun dato.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Stato coda review</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Stato</th>
                                    <th style="width: 120px;">Righe</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($unmatchedByStatus as $row)
                                    <tr>
                                        <td class="fw-semibold">{{ strtoupper((string) $row->status) }}</td>
                                        <td>{{ $row->count }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="text-center text-muted p-4">Nessun dato.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Per mese</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Mese</th>
                                    <th style="width: 120px;">N. fatture</th>
                                    <th style="width: 160px;">Totale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($byMonth as $row)
                                    <tr>
                                        <td>{{ $row->month }}</td>
                                        <td>{{ $row->count }}</td>
                                        <td>€ {{ number_format((float)$row->total_amount, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted p-4">Nessun dato.</td></tr>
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
