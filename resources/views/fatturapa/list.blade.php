@extends('layouts.app')

@section('title', 'FatturaPA - Inviate')

@section('content')
@php
    $badgeClass = function (?string $status): string {
        return match ($status) {
            'sent' => 'bg-primary',
            'accepted' => 'bg-success',
            'rejected' => 'bg-danger',
            'notified' => 'bg-info text-dark',
            'error' => 'bg-danger',
            default => 'bg-secondary',
        };
    };

    $statusLabels = [
        'draft' => 'Bozza',
        'sent' => 'Inviata',
        'accepted' => 'Accettata',
        'rejected' => 'Rifiutata',
        'notified' => 'Notificata',
        'error' => 'Errore',
    ];
@endphp

<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('fatturapa.dashboard') }}" class="text-decoration-none">FatturaPA</a>
                <span class="mx-1">/</span>
                <span>Inviate</span>
            </div>
            <h1 class="mb-0">Fatture inviate</h1>
            <div class="text-muted">Storico invii e stato presso SDI</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if((bool) config('features.fatturapa_send'))
                <a href="{{ route('fatturapa.to-send') }}" class="btn btn-primary">
                    <i class="bi bi-send me-1"></i> Da inviare
                </a>
            @endif
            <a href="{{ route('fatturapa.notifications') }}" class="btn btn-outline-secondary">
                <i class="bi bi-bell me-1"></i> Notifiche
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('fatturapa.list') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label mb-1">Cerca</label>
                    <input type="search" name="search" class="form-control" placeholder="Numero fattura o cliente" value="{{ request('search') }}">
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label mb-1">Stato FatturaPA</label>
                    <select name="status" class="form-select">
                        <option value="">Tutti</option>
                        @foreach(['sent','accepted','rejected','notified','error','draft'] as $st)
                            <option value="{{ $st }}" {{ (string) request('status') === (string) $st ? 'selected' : '' }}>{{ $statusLabels[$st] ?? strtoupper($st) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-2">
                    <label class="form-label mb-1">Per pagina</label>
                    <select name="per_page" class="form-select">
                        @foreach([10, 15, 25, 50] as $n)
                            <option value="{{ $n }}" {{ (string) request('per_page', '15') === (string) $n ? 'selected' : '' }}>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-2 d-flex gap-2">
                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bi bi-search me-1"></i> Filtra
                    </button>
                    <a class="btn btn-outline-secondary" href="{{ route('fatturapa.list') }}">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @if($invoices->count())
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead>
                            <tr>
                                <th style="width: 140px;">Numero</th>
                                <th>Cliente</th>
                                <th style="width: 150px;">Inviata il</th>
                                <th style="width: 140px;">Stato</th>
                                <th style="width:1%;white-space:nowrap;">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoices as $invoice)
                                <tr>
                                    <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                                    <td>{{ $invoice->customer->company_name ?? '-' }}</td>
                                    <td>{{ $invoice->fatturapa_sent_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        <span class="badge {{ $badgeClass($invoice->fatturapa_status) }}">
                                            {{ $statusLabels[$invoice->fatturapa_status] ?? strtoupper((string) $invoice->fatturapa_status) }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="{{ route('fatturapa.show', $invoice) }}" class="btn btn-sm btn-outline-primary" title="Dettagli">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <a href="{{ route('fatturapa.download-xml', $invoice) }}" class="btn btn-sm btn-outline-secondary" title="Scarica XML">
                                                <i class="bi bi-file-earmark-code"></i>
                                            </a>
                                            <a href="{{ route('fatturapa.download-receipt', $invoice) }}" class="btn btn-sm btn-outline-secondary" title="Scarica ricevuta">
                                                <i class="bi bi-file-earmark-text"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-center mt-3">
                    {{ $invoices->appends(request()->query())->links('pagination::bootstrap-5') }}
                </div>
            @else
                <div class="text-muted">Nessuna fattura inviata trovata con i filtri selezionati.</div>
            @endif
        </div>
    </div>
</div>
@endsection
