@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $paymentMethodOptions = [
            'bonifico' => 'Bonifico',
            'contanti' => 'Contanti',
            'carta' => 'Carta',
            'assegno' => 'Assegno',
            'sdd_rid' => 'SDD / RID',
            'altro' => 'Altro',
        ];
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-cash-coin me-2"></i>Pagamenti</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline-secondary">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a href="{{ route('accounting.scadenze.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-calendar-check"></i> Scadenze
            </a>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('accounting.pagamenti.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-8">
                    <label class="form-label">Ricerca</label>
                    <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Fornitore, numero fattura, riferimento, metodo...">
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label">Per pagina</label>
                    <select name="per_page" class="form-select" onchange="this.form.submit()">
                        @foreach([25, 50, 100] as $n)
                            <option value="{{ $n }}" {{ (int)request('per_page', 25) === $n ? 'selected' : '' }}>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex" style="gap: .5rem;">
                    <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search"></i> Cerca</button>
                    <a href="{{ route('accounting.pagamenti.index') }}" class="btn btn-outline-secondary w-100"><i class="bi bi-x-circle"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped mb-0 align-middle">
                    <thead>
                        <tr>
                            <th style="width: 90px;">ID</th>
                            <th style="width: 120px;">Data</th>
                            <th>Fattura / Controparte</th>
                            <th style="width: 140px;" class="text-end">Importo</th>
                            <th style="width: 160px;">Metodo</th>
                            <th style="width: 200px;">Riferimento</th>
                            <th style="width: 140px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pagamenti as $p)
                            <tr>
                                <td>{{ $p->id }}</td>
                                <td>{{ $p->data_pagamento?->format('d/m/Y') ?? 'N/D' }}</td>
                                <td>
                                    @if($p->receivedInvoice)
                                        <div class="mb-1"><span class="badge bg-secondary">Fornitore</span></div>
                                        <div class="fw-semibold">{{ $p->receivedInvoice->invoice_number ?? ('#'.$p->receivedInvoice->id) }}</div>
                                        <div class="text-muted small">{{ $p->receivedInvoice->supplier_name ?? '—' }}</div>
                                    @elseif($p->invoice)
                                        <div class="mb-1"><span class="badge bg-primary">Cliente</span></div>
                                        <div class="fw-semibold">{{ $p->invoice->invoice_number ?? ('#'.$p->invoice->id) }}</div>
                                        <div class="text-muted small">{{ $p->invoice->customer?->company_name ?? '—' }}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-end">€ {{ number_format((float)($p->importo ?? 0), 2, ',', '.') }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $paymentMethodOptions[$p->metodo] ?? ($p->metodo ?? '—') }}</div>
                                    <div class="text-muted small">{{ $p->strumento ?? '—' }}</div>
                                </td>
                                <td>{{ $p->riferimento ?? '—' }}</td>
                                <td class="text-end">
                                    @if($p->primaNota)
                                        <a href="{{ route('accounting.prima-nota.show', $p->primaNota) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-journal-text"></i> Prima nota
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Nessun pagamento</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white">
            {{ $pagamenti->links() }}
        </div>
    </div>
</div>
@endsection
