@extends('layouts.app')

@section('title', 'Dettaglio notifica')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('notifications.index') }}" class="text-decoration-none">Notifiche</a>
                <span class="mx-1">/</span>
                <span>Dettaglio</span>
            </div>
            <h1 class="mb-0">Dettaglio notifica</h1>
            <div class="text-muted">{{ $notification->description ?: 'Notifica' }}</div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            @php
                $uri = data_get($notification->notification_data, 'URI');
                $hasUri = is_string($uri) && trim($uri) !== '';
                $poolDir = data_get($notification->notification_data, 'Direzione') ?? data_get($notification->notification_data, 'Direction');
                $poolTipo = data_get($notification->notification_data, 'Tipo') ?? data_get($notification->notification_data, 'Type');
                $canImport = ($poolDir === 'Acquisto' && $poolTipo === 'Ricezione');
            @endphp

            @if(empty($notification->file_path) && $hasUri)
                <form method="POST" action="{{ route('notifications.fetch-file', $notification) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-outline-info" onclick="return confirm('Scaricare e salvare il file dal Pool (URI) per questa notifica?')">
                        <i class="bi bi-cloud-arrow-down me-1"></i> Scarica da Pool (URI)
                    </button>
                </form>
            @endif

            @if(!empty($notification->file_path))
                <a href="{{ route('notifications.download-file', $notification) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-download me-1"></i> Scarica file
                </a>
            @endif

            @if($canImport && empty($notification->received_invoice_id) && ($notification->status ?? null) === 'pending')
                <form method="POST" action="{{ route('notifications.import-received-invoice', $notification) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-outline-primary" onclick="return confirm('Creare la fattura passiva partendo da questa notifica Pool?')">
                        <i class="bi bi-plus-circle me-1"></i> Crea fattura passiva
                    </button>
                </form>
            @endif

            @if(($notification->status ?? null) === 'pending')
                <form method="POST" action="{{ route('notifications.mark-processed', $notification) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-outline-success" onclick="return confirm('Marcare come processata?')">
                        <i class="bi bi-check2 me-1"></i> Marca processata
                    </button>
                </form>
            @endif

            @if($notification->invoice)
                <a href="{{ route('invoices.show', $notification->invoice) }}#fatturapa" class="btn btn-outline-primary">
                    <i class="bi bi-eye me-1"></i> Apri fattura
                </a>
            @endif
            <a href="{{ route('notifications.index') }}" class="btn btn-outline-secondary">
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
                        <div class="text-muted small">Direzione</div>
                        <div class="fw-semibold">{{ $direction ?? '-' }}</div>
                    </div>

                    <div class="mb-2">
                        <div class="text-muted small">Tipo</div>
                        <div class="fw-semibold">{{ $tipo ?? ($notification->notification_type ?? '-') }}</div>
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

                    @if($notification->receivedInvoice)
                        <hr>
                        <div class="mb-0">
                            <div class="text-muted small">Fattura ricevuta collegata</div>
                            <div class="fw-semibold">
                                <a class="text-decoration-none" href="{{ route('passive-invoices.show', $notification->receivedInvoice) }}">
                                    {{ $notification->receivedInvoice->invoice_number ?: ('#' . $notification->receivedInvoice->id) }}
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-3">Dati</h5>
                    <div class="text-muted small mb-2">Le URL (es. SAS/URI) vengono mascherate.</div>
                    <pre class="bg-light border rounded p-2 mb-0" style="max-height: 520px; overflow:auto;">{{ json_encode($safeData ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
