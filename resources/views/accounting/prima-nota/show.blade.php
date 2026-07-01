@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="mb-1"><i class="bi bi-journal-text me-2"></i>Prima Nota #{{ $primaNota->id }}</h1>
            <div class="text-muted">{{ $primaNota->tipo }} · {{ $primaNota->data_registrazione?->format('d/m/Y') ?? 'N/D' }}</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.prima-nota.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Indietro
            </a>
            @if($primaNota->receivedInvoice)
                <a href="{{ route('passive-invoices.show', $primaNota->receivedInvoice) }}" class="btn btn-outline-primary">
                    <i class="bi bi-box-arrow-in-down"></i> Fattura passiva
                </a>
            @elseif($primaNota->invoice)
                <a href="{{ route('invoices.show', $primaNota->invoice) }}" class="btn btn-outline-primary">
                    <i class="bi bi-box-arrow-up-right"></i> Fattura cliente
                </a>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Dati registrazione</div>
                <div class="card-body">
                    <div class="mb-2"><span class="text-muted">Descrizione:</span> <span class="fw-semibold">{{ $primaNota->descrizione ?? '—' }}</span></div>
                    <div class="mb-2"><span class="text-muted">Controparte:</span> {{ $primaNota->controparte_nome ?? '—' }} ({{ $primaNota->controparte_piva ?? '—' }})</div>
                    <hr>
                    <div class="d-flex justify-content-between"><div class="text-muted">Imponibile</div><div>€ {{ number_format((float)($primaNota->imponibile ?? 0), 2, ',', '.') }}</div></div>
                    <div class="d-flex justify-content-between"><div class="text-muted">IVA</div><div>€ {{ number_format((float)($primaNota->iva ?? 0), 2, ',', '.') }}</div></div>
                    <div class="d-flex justify-content-between"><div class="text-muted">Totale</div><div class="fw-semibold">€ {{ number_format((float)($primaNota->totale ?? 0), 2, ',', '.') }}</div></div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <div class="fw-semibold">Scritture contabili</div>
                    <div class="text-muted small">
                        {{ $showDoubleEntry ? 'Dare/Avere devono quadrare' : 'Nascoste in modalita semplificata' }}
                    </div>
                </div>
                <div class="card-body p-0">
                    @if(!$showDoubleEntry)
                        <div class="p-4 text-muted">
                            Le scritture in partita doppia vengono generate internamente, ma non sono esposte quando l'azienda e impostata in regime semplificato.
                        </div>
                    @else
                    <div class="table-responsive">
                        <table class="table table-striped mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Conto</th>
                                    <th style="width: 90px;">Sezione</th>
                                    <th style="width: 140px;" class="text-end">Importo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $dare = 0;
                                    $avere = 0;
                                @endphp
                                @forelse($primaNota->movimenti as $m)
                                    @php
                                        $imp = (float)($m->importo ?? 0);
                                        if ($m->sezione === 'dare') { $dare += $imp; } else { $avere += $imp; }
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $m->conto?->formatted_code ?? '—' }} - {{ $m->conto?->name ?? '—' }}</div>
                                            <div class="text-muted small">{{ $m->descrizione ?? '—' }}</div>
                                        </td>
                                        <td>
                                            <span class="badge {{ $m->sezione === 'dare' ? 'bg-success' : 'bg-primary' }}">{{ strtoupper($m->sezione) }}</span>
                                        </td>
                                        <td class="text-end">€ {{ number_format($imp, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted py-4">Nessuna scrittura disponibile per questa prima nota</td></tr>
                                @endforelse
                            </tbody>
                            @if($primaNota->movimenti->count() > 0)
                                <tfoot>
                                    <tr>
                                        <th class="text-end">Totale</th>
                                        <th>
                                            <div class="small text-muted">Dare: € {{ number_format($dare, 2, ',', '.') }}</div>
                                            <div class="small text-muted">Avere: € {{ number_format($avere, 2, ',', '.') }}</div>
                                        </th>
                                        <th class="text-end">
                                            @php $balanced = abs($dare - $avere) <= 0.01; @endphp
                                            <span class="badge {{ $balanced ? 'bg-success' : 'bg-danger' }}">
                                                {{ $balanced ? 'QUADRATA' : 'NON QUADRATA' }}
                                            </span>
                                        </th>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
