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
        <h1><i class="bi bi-calendar-check me-2"></i>Scadenze</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline-secondary">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a href="{{ route('accounting.pagamenti.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-cash-coin"></i> Pagamenti
            </a>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('accounting.scadenze.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label">Ricerca</label>
                    <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Cliente, fornitore, P.IVA, numero fattura...">
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label">Tipo</label>
                    <select name="type" class="form-select">
                        <option value="all" {{ $type === 'all' ? 'selected' : '' }}>Tutte</option>
                        <option value="customer" {{ $type === 'customer' ? 'selected' : '' }}>Clienti</option>
                        <option value="supplier" {{ $type === 'supplier' ? 'selected' : '' }}>Fornitori</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label">Stato</label>
                    <select name="status" class="form-select">
                        <option value="open" {{ $status === 'open' ? 'selected' : '' }}>Aperte (open + partial)</option>
                        <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Pagate</option>
                        <option value="partial" {{ $status === 'partial' ? 'selected' : '' }}>Parziali</option>
                    </select>
                </div>
                <div class="col-12 col-md-1">
                    <label class="form-label">Per pagina</label>
                    <select name="per_page" class="form-select" onchange="this.form.submit()">
                        @foreach([25, 50, 100] as $n)
                            <option value="{{ $n }}" {{ (int)request('per_page', 25) === $n ? 'selected' : '' }}>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex" style="gap: .5rem;">
                    <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search"></i> Cerca</button>
                    <a href="{{ route('accounting.scadenze.index') }}" class="btn btn-outline-secondary w-100"><i class="bi bi-x-circle"></i> Reset</a>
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
                            <th style="width: 120px;">Scadenza</th>
                            <th>Documento / Controparte</th>
                            <th style="width: 140px;" class="text-end">Importo</th>
                            <th style="width: 140px;" class="text-end">Pagato</th>
                            <th style="width: 140px;" class="text-end">Residuo</th>
                            <th style="width: 110px;">Stato</th>
                            <th style="width: 240px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($scadenze as $s)
                            @php
                                $residuo = (float)($s->residuo ?? 0);
                                $badge = match($s->stato) {
                                    'paid' => 'bg-success',
                                    'partial' => 'bg-warning text-dark',
                                    'open' => 'bg-secondary',
                                    default => 'bg-light text-dark'
                                };
                            @endphp
                            <tr>
                                <td>{{ $s->id }}</td>
                                <td>{{ $s->data_scadenza?->format('d/m/Y') ?? 'N/D' }}</td>
                                <td>
                                    @if($s->receivedInvoice)
                                        <div class="mb-1"><span class="badge bg-secondary">Fornitore</span></div>
                                        <div class="fw-semibold">{{ $s->receivedInvoice->invoice_number ?? ('#'.$s->receivedInvoice->id) }}</div>
                                        <div class="text-muted small">{{ $s->receivedInvoice->supplier_name ?? '—' }} · P.IVA {{ $s->receivedInvoice->supplier_vat ?? '—' }}</div>
                                    @elseif($s->invoice)
                                        <div class="mb-1"><span class="badge bg-primary">Cliente</span></div>
                                        <div class="fw-semibold">{{ $s->invoice->invoice_number ?? ('#'.$s->invoice->id) }}</div>
                                        <div class="text-muted small">{{ $s->invoice->customer?->company_name ?? '—' }} @if($s->invoice->customer?->vat_number) · P.IVA {{ $s->invoice->customer->vat_number }} @endif</div>
                                        @if($s->descrizione)
                                            <div class="text-muted small">{{ $s->descrizione }}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">Non collegata</span>
                                    @endif
                                </td>
                                <td class="text-end">€ {{ number_format((float)($s->importo ?? 0), 2, ',', '.') }}</td>
                                <td class="text-end">€ {{ number_format((float)($s->importo_pagato ?? 0), 2, ',', '.') }}</td>
                                <td class="text-end fw-semibold">€ {{ number_format($residuo, 2, ',', '.') }}</td>
                                <td><span class="badge {{ $badge }}">{{ strtoupper($s->stato ?? 'N/A') }}</span></td>
                                <td class="text-end">
                                    @if($s->receivedInvoice)
                                        <a href="{{ route('passive-invoices.show', $s->receivedInvoice) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-box-arrow-in-down"></i> Fattura
                                        </a>
                                    @elseif($s->invoice)
                                        <a href="{{ route('invoices.show', $s->invoice) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-box-arrow-up-right"></i> Fattura
                                        </a>
                                    @endif

                                    @if($s->stato !== 'paid' && $residuo > 0 && ($s->receivedInvoice || $s->invoice))
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#payModal{{ $s->id }}">
                                            <i class="bi bi-cash-coin"></i> {{ $s->receivedInvoice ? 'Paga' : 'Incassa' }}
                                        </button>

                                        <div class="modal fade" id="payModal{{ $s->id }}" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">{{ $s->receivedInvoice ? 'Registra pagamento' : 'Registra incasso' }}</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <form method="POST" action="{{ route('accounting.scadenze.pay', $s) }}">
                                                        @csrf
                                                        <div class="modal-body">
                                                            <div class="mb-2">
                                                                <div class="text-muted small">Fattura</div>
                                                                <div class="fw-semibold">
                                                                    @if($s->receivedInvoice)
                                                                        {{ $s->receivedInvoice?->invoice_number ?? '—' }} · {{ $s->receivedInvoice?->supplier_name ?? '—' }}
                                                                    @else
                                                                        {{ $s->invoice?->invoice_number ?? '—' }} · {{ $s->invoice?->customer?->company_name ?? '—' }}
                                                                    @endif
                                                                </div>
                                                            </div>

                                                            <div class="row g-2">
                                                                <div class="col-12 col-md-6">
                                                                    <label class="form-label">Data pagamento</label>
                                                                    <input type="date" name="data_pagamento" class="form-control" value="{{ now()->toDateString() }}">
                                                                </div>
                                                                <div class="col-12 col-md-6">
                                                                    <label class="form-label">Importo</label>
                                                                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ number_format($residuo, 2, '.', '') }}" required>
                                                                    <div class="form-text">Residuo: € {{ number_format($residuo, 2, ',', '.') }}</div>
                                                                </div>
                                                                <div class="col-12 col-md-6">
                                                                    <label class="form-label">Metodo</label>
                                                                    <select name="metodo" class="form-select" required>
                                                                        <option value="" selected disabled>Seleziona il metodo...</option>
                                                                        @foreach($paymentMethodOptions as $methodValue => $methodLabel)
                                                                            <option value="{{ $methodValue }}" {{ old('metodo') === $methodValue ? 'selected' : '' }}>{{ $methodLabel }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                </div>
                                                                <div class="col-12 col-md-6">
                                                                    <label class="form-label">Strumento</label>
                                                                    <select name="strumento_conto_id" class="form-select" required>
                                                                        <option value="">Seleziona banca, cassa o altro mastrino...</option>
                                                                        @foreach(($conti ?? collect()) as $conto)
                                                                            <option value="{{ $conto->id }}" data-hint="{{ $conto->select_hint }}" {{ (string) old('strumento_conto_id') === (string) $conto->id ? 'selected' : '' }}>
                                                                                {{ $conto->select_label }}
                                                                            </option>
                                                                        @endforeach
                                                                    </select>
                                                                </div>
                                                                <div class="col-12">
                                                                    <label class="form-label">Riferimento</label>
                                                                    <input type="text" name="riferimento" class="form-control" placeholder="CRO / TRN / nota...">
                                                                </div>
                                                                <div class="col-12">
                                                                    <label class="form-label">Note</label>
                                                                    <textarea name="note" class="form-control" rows="2"></textarea>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annulla</button>
                                                            <button type="submit" class="btn btn-primary" onclick="return confirm('Registrare il pagamento?')">
                                                                <i class="bi bi-check2"></i> Conferma
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Nessuna scadenza</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white">
            {{ $scadenze->links() }}
        </div>
    </div>
</div>
@endsection
