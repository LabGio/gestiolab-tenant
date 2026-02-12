@extends('layouts.app')

@section('title', 'FatturaPA - Notifiche')

@section('content')
@php
    $statusLabels = [
        'pending' => 'In sospeso',
        'processed' => 'Processata',
        'failed' => 'Fallita',
    ];
@endphp

<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('fatturapa.dashboard') }}" class="text-decoration-none">FatturaPA</a>
                <span class="mx-1">/</span>
                <span>Notifiche</span>
            </div>
            <h1 class="mb-0">Notifiche</h1>
            <div class="text-muted">Eventi e ricevute dal sistema FatturaPA</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if((bool) config('features.fatturapa_send'))
                <a href="{{ route('fatturapa.to-send') }}" class="btn btn-primary">
                    <i class="bi bi-send me-1"></i> Da inviare
                </a>
            @endif
            <a href="{{ route('fatturapa.list') }}" class="btn btn-outline-primary">
                <i class="bi bi-list-check me-1"></i> Inviate
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('fatturapa.notifications') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label mb-1">Tipo</label>
                    <input type="text" name="type" class="form-control" placeholder="es. MC, RC, NS, ..." value="{{ request('type') }}">
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label mb-1">Stato</label>
                    <select name="status" class="form-select">
                        <option value="">Tutti</option>
                        @foreach(['pending','processed','failed'] as $st)
                            <option value="{{ $st }}" {{ (string) request('status') === (string) $st ? 'selected' : '' }}>{{ $statusLabels[$st] ?? $st }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-2 d-flex gap-2">
                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bi bi-search me-1"></i> Filtra
                    </button>
                    <a class="btn btn-outline-secondary" href="{{ route('fatturapa.notifications') }}">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @if($notifications->count())
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead>
                            <tr>
                                <th>Descrizione</th>
                                <th style="width: 140px;">Tipo</th>
                                <th style="width: 140px;">Stato</th>
                                <th style="width: 170px;">Ricevuta</th>
                                <th style="width: 140px;">Fattura</th>
                                <th style="width: 1%; white-space: nowrap;">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($notifications as $n)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $n->description ?: 'Notifica' }}</div>
                                        <div class="text-muted small">ID: {{ $n->fatturapa_notification_id ?? '-' }}</div>
                                    </td>
                                    <td>{{ $n->notification_type ?? '-' }}</td>
                                    <td>
                                        <span class="badge {{ $n->status === 'pending' ? 'bg-warning text-dark' : ($n->status === 'processed' ? 'bg-success' : 'bg-danger') }}">
                                            {{ strtoupper($n->status) }}
                                        </span>
                                    </td>
                                    <td>{{ $n->received_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        @if($n->invoice)
                                            <a href="{{ route('fatturapa.show', $n->invoice) }}" class="text-decoration-none">{{ $n->invoice->invoice_number }}</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('fatturapa.notification-detail', $n) }}" class="btn btn-sm btn-outline-primary" title="Dettaglio">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-center mt-3">
                    {{ $notifications->appends(request()->query())->links('pagination::bootstrap-5') }}
                </div>
            @else
                <div class="text-muted">Nessuna notifica trovata con i filtri selezionati.</div>
            @endif
        </div>
    </div>
</div>
@endsection
