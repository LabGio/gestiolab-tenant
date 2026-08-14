@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $statusLabels = [
            'received' => 'Ricevuta',
            'partially_processed' => 'Parzialmente processata',
            'processed' => 'Processata',
            'archived' => 'Archiviata',
        ];

        $statusBadgeLabels = [
            'received' => 'RICEVUTA',
            'partially_processed' => 'PARZIALMENTE PROCESSATA',
            'processed' => 'PROCESSATA',
            'archived' => 'ARCHIVIATA',
        ];
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-box-arrow-in-down me-2"></i>Fatture ricevute</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('passive-invoices.dashboard') }}" class="btn btn-outline-secondary">
                <i class="bi bi-speedometer2"></i> Panoramica
            </a>
            <form method="POST" action="{{ route('passive-invoices.download-all') }}">
                @csrf
                <button type="submit" class="btn btn-primary" onclick="return confirm('Scaricare nuove fatture ricevute da FatturaPA?')">
                    <i class="bi bi-cloud-arrow-down"></i> Scarica nuove
                </button>
            </form>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('passive-invoices.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label">Ricerca</label>
                    <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Numero, fornitore, P.IVA, stato...">
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label">Stato</label>
                    <select name="status" class="form-select">
                        <option value="">Tutti</option>
                        <option value="received" {{ $status === 'received' ? 'selected' : '' }}>Ricevuta</option>
                        <option value="partially_processed" {{ $status === 'partially_processed' ? 'selected' : '' }}>Parzialmente processata</option>
                        <option value="processed" {{ $status === 'processed' ? 'selected' : '' }}>Processata</option>
                        <option value="archived" {{ $status === 'archived' ? 'selected' : '' }}>Archiviata</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label">Fornitore</label>
                    <select name="supplier_id" class="form-select">
                        <option value="">Tutti</option>
                        @foreach(($suppliers ?? []) as $s)
                            @php
                                $label = $s->company_name;
                                if (!empty($s->vat_number)) {
                                    $label .= ' — ' . $s->vat_number;
                                }
                            @endphp
                            <option value="{{ $s->id }}" {{ (string)($supplierId ?? request('supplier_id')) === (string)$s->id ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label">Per pagina</label>
                    <select name="per_page" class="form-select" onchange="this.form.submit()">
                        @foreach([15, 25, 50, 100] as $n)
                            <option value="{{ $n }}" {{ (int)request('per_page', 15) === $n ? 'selected' : '' }}>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex" style="gap: .5rem;">
                    <button type="submit" class="btn btn-outline-primary w-100">
                        <i class="bi bi-search"></i> Cerca
                    </button>
                    <a href="{{ route('passive-invoices.index') }}" class="btn btn-outline-secondary w-100">
                        <i class="bi bi-x-circle"></i> Azzera
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap" style="gap: .5rem;">
            <div class="fw-semibold">Fatture ricevute</div>
            <a href="{{ route('passive-invoices.unmatched-products') }}" class="btn btn-sm btn-outline-warning">
                <i class="bi bi-link-45deg"></i> Prodotti non agganciati
            </a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped mb-0 align-middle">
                    <thead>
                        <tr>
                            <th style="width: 80px;">ID</th>
                            <th style="width: 150px;">Numero</th>
                            <th>Fornitore</th>
                            <th style="width: 120px;">Data</th>
                            <th style="width: 140px;">Totale</th>
                            <th style="width: 120px;">Stato</th>
                            <th style="width: 280px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoices as $invoice)
                            <tr>
                                <td>{{ $invoice->id }}</td>
                                <td class="fw-semibold">{{ $invoice->invoice_number ?: 'N/D' }}</td>
                                <td>
                                    <div class="fw-semibold">
                                        @if($invoice->supplier)
                                            <a class="text-decoration-none" href="{{ route('suppliers.show', $invoice->supplier) }}">{{ $invoice->supplier_name ?: $invoice->supplier->company_name }}</a>
                                        @else
                                            {{ $invoice->supplier_name ?: 'N/D' }}
                                        @endif
                                    </div>
                                    <div class="text-muted small">P.IVA: {{ $invoice->supplier_vat ?: 'N/D' }}</div>
                                </td>
                                <td>{{ $invoice->invoice_date?->format('d/m/Y') ?? 'N/D' }}</td>
                                <td>€ {{ number_format((float)$invoice->total, 2, ',', '.') }}</td>
                                <td>
                                    @php
                                        $badge = match($invoice->status) {
                                            'received' => 'bg-warning text-dark',
                                            'partially_processed' => 'bg-info text-dark',
                                            'processed' => 'bg-success',
                                            'archived' => 'bg-secondary',
                                            default => 'bg-light text-dark'
                                        };
                                    @endphp
                                    <span class="badge {{ $badge }}">{{ $statusBadgeLabels[$invoice->status ?? ''] ?? 'N/D' }}</span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('passive-invoices.show', $invoice) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye"></i> Dettaglio
                                    </a>
                                    <a href="{{ route('passive-invoices.download-xml', $invoice) }}" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-download"></i> XML
                                    </a>

                                    @if(in_array($invoice->status, ['received', 'partially_processed'], true))
                                        <form method="POST" action="{{ route('passive-invoices.process', $invoice) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success" onclick="return confirm('Processare questa fattura?')">
                                                <i class="bi bi-check2"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if($invoice->status === 'processed')
                                        <form method="POST" action="{{ route('passive-invoices.archive', $invoice) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-dark" onclick="return confirm('Archiviare questa fattura?')">
                                                <i class="bi bi-archive"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted p-4">Nessuna fattura trovata.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">
        {{ $invoices->appends(request()->query())->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
