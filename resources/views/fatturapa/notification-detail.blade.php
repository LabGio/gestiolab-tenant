@extends('layouts.app')

@section('title', 'FatturaPA - Dettaglio notifica')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('fatturapa.dashboard') }}" class="text-decoration-none">FatturaPA</a>
                <span class="mx-1">/</span>
                <a href="{{ route('fatturapa.notifications') }}" class="text-decoration-none">Notifiche</a>
                <span class="mx-1">/</span>
                <span>Dettaglio</span>
            </div>
            <h1 class="mb-0">Dettaglio notifica</h1>
            <div class="text-muted">{{ $notification->description ?: 'Notifica' }}</div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            @if($notification->invoice)
                <a href="{{ route('fatturapa.show', $notification->invoice) }}" class="btn btn-outline-primary">
                    <i class="bi bi-eye me-1"></i> Apri invio fattura
                </a>
            @endif
            <a href="{{ route('fatturapa.notifications') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Torna alle notifiche
            </a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-3">Riepilogo</h5>

                    <div class="mb-2">
                        <div class="text-muted small">Tipo</div>
                        <div class="fw-semibold">{{ $notification->notification_type ?? '-' }}</div>
                    </div>
                    <div class="mb-2">
                        <div class="text-muted small">Stato</div>
                        <div class="fw-semibold">{{ strtoupper($notification->status ?? '-') }}</div>
                    </div>
                    <div class="mb-2">
                        <div class="text-muted small">Ricevuta il</div>
                        <div class="fw-semibold">{{ $notification->received_at?->format('d/m/Y H:i') ?? '-' }}</div>
                    </div>
                    <div class="mb-2">
                        <div class="text-muted small">Processata il</div>
                        <div class="fw-semibold">{{ $notification->processed_at?->format('d/m/Y H:i') ?? '-' }}</div>
                    </div>

                    @if($notification->invoice)
                        <hr>
                        <div class="mb-0">
                            <div class="text-muted small">Fattura</div>
                            <div class="fw-semibold">{{ $notification->invoice->invoice_number }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-3">Dati</h5>
                    <pre class="bg-light border rounded p-2 mb-0" style="max-height: 520px; overflow:auto;">{{ json_encode($notification->notification_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
