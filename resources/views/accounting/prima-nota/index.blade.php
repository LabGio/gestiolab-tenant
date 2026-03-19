@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-journal-text me-2"></i>Prima Nota</h1>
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
            <form method="GET" action="{{ route('accounting.prima-nota.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label">Ricerca</label>
                    <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Descrizione, cliente/fornitore, P.IVA, numero fattura...">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label">Tipo</label>
                    <select name="tipo" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($tipi as $t)
                            <option value="{{ $t }}" {{ $tipo === $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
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
                    <a href="{{ route('accounting.prima-nota.index') }}" class="btn btn-outline-secondary w-100"><i class="bi bi-x-circle"></i> Reset</a>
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
                            <th style="width: 80px;">ID</th>
                            <th style="width: 120px;">Data</th>
                            <th style="width: 210px;">Tipo</th>
                            <th>Descrizione</th>
                            <th style="width: 140px;" class="text-end">Totale</th>
                            <th style="width: 120px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($primaNote as $pn)
                            <tr>
                                <td>{{ $pn->id }}</td>
                                <td>{{ $pn->data_registrazione?->format('d/m/Y') ?? 'N/D' }}</td>
                                <td><span class="badge bg-light text-dark">{{ $pn->tipo }}</span></td>
                                <td>
                                    <div class="fw-semibold">{{ $pn->descrizione ?? '—' }}</div>
                                    <div class="text-muted small">
                                        {{ $pn->controparte_nome ?? '—' }}
                                        @if($pn->receivedInvoice)
                                            · Fattura: {{ $pn->receivedInvoice->invoice_number ?? ('#'.$pn->receivedInvoice->id) }}
                                        @elseif($pn->invoice)
                                            · Fattura: {{ $pn->invoice->invoice_number ?? ('#'.$pn->invoice->id) }}
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end">€ {{ number_format((float)($pn->totale ?? 0), 2, ',', '.') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('accounting.prima-nota.show', $pn) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye"></i> Dettaglio
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Nessun movimento in prima nota</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white">
            {{ $primaNote->links() }}
        </div>
    </div>
</div>
@endsection
