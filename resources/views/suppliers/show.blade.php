@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $supplierStatusLabels = [
            'ACTIVE' => 'Attivo',
            'INACTIVE' => 'Inattivo',
        ];
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="mb-0"><i class="bi bi-truck me-2"></i>{{ $supplier->company_name }}</h1>
            <div class="text-muted">P.IVA: {{ $supplier->vat_number ?: '—' }} · CF: {{ $supplier->tax_code ?: '—' }}</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('suppliers.edit', $supplier) }}" class="btn btn-outline-primary">
                <i class="bi bi-pencil"></i> Modifica
            </a>
            <a href="{{ route('suppliers.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Indietro
            </a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Dettagli</div>
                <div class="card-body">
                    <div class="mb-2">
                        <div class="text-muted small">Stato</div>
                        <span class="badge {{ $supplier->status === 'ACTIVE' ? 'bg-success' : 'bg-secondary' }}">{{ $supplier->status ? ($supplierStatusLabels[$supplier->status] ?? $supplier->status) : '' }}</span>
                    </div>
                    <div class="mb-2">
                        <div class="text-muted small">Email</div>
                        <div class="fw-semibold">{{ $supplier->email ?: '—' }}</div>
                    </div>
                    <div class="mb-2">
                        <div class="text-muted small">Telefono</div>
                        <div class="fw-semibold">{{ $supplier->phone ?: '—' }}</div>
                    </div>
                    <div class="mb-2">
                        <div class="text-muted small">Termini pagamento</div>
                        <div class="fw-semibold">{{ (int)($supplier->payment_terms ?? 0) }} giorni</div>
                    </div>
                    <div class="mb-2">
                        <div class="text-muted small">Indirizzo</div>
                        <div class="fw-semibold">{{ $supplier->address ?: '—' }}</div>
                    </div>
                    @if($supplier->notes)
                        <hr>
                        <div>
                            <div class="text-muted small">Note</div>
                            <div>{{ $supplier->notes }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Ultime fatture passive</span>
                    <span class="badge bg-light text-dark">Totale: {{ $supplier->received_invoices_count }}</span>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Numero</th>
                                    <th>Data</th>
                                    <th class="text-end">Totale</th>
                                    <th>Stato</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($lastInvoices as $inv)
                                    <tr>
                                        <td>{{ $inv->id }}</td>
                                        <td>{{ $inv->invoice_number ?: '—' }}</td>
                                        <td>{{ $inv->invoice_date?->format('d/m/Y') ?? '—' }}</td>
                                        <td class="text-end">€ {{ number_format((float)$inv->total, 2, ',', '.') }}</td>
                                        <td><span class="badge bg-light text-dark">{{ strtoupper($inv->status ?? 'N/A') }}</span></td>
                                        <td class="text-end">
                                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('passive-invoices.show', $inv) }}">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-muted">Nessuna fattura associata.</td>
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
@endsection
