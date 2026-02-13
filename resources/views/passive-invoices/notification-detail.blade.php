@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('passive-invoices.dashboard') }}" class="text-decoration-none">Fatture passive</a>
                <span class="mx-1">/</span>
                <a href="{{ route('passive-invoices.notifications') }}" class="text-decoration-none">Notifiche (Pool)</a>
                <span class="mx-1">/</span>
                <span>Dettaglio</span>
            </div>
            <h1 class="mb-0">Dettaglio notifica (Pool)</h1>
            <div class="text-muted">{{ $notification->description ?: 'Notifica' }}</div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            @php
                $uri = data_get($notification->notification_data, 'URI');
                $hasUri = is_string($uri) && trim($uri) !== '';
            @endphp

            @if(empty($notification->file_path) && $hasUri)
                <form method="POST" action="{{ route('passive-invoices.notifications.fetch-file', $notification) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-outline-info" onclick="return confirm('Scaricare e salvare il file dal Pool (URI) per questa notifica?')">
                        <i class="bi bi-cloud-arrow-down me-1"></i> Scarica da Pool (URI)
                    </button>
                </form>
            @endif

            @if(!empty($notification->file_path))
                <a href="{{ route('passive-invoices.notifications.download-file', $notification) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-download me-1"></i> Scarica file
                </a>
            @endif

            @if(($notification->status ?? null) === 'pending')
                <form method="POST" action="{{ route('passive-invoices.notifications.mark-processed', $notification) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-outline-success" onclick="return confirm('Marcare come processata?')">
                        <i class="bi bi-check2 me-1"></i> Marca processata
                    </button>
                </form>
            @endif

            <a href="{{ route('passive-invoices.notifications') }}" class="btn btn-outline-primary">
                <i class="bi bi-arrow-left me-1"></i> Torna elenco
            </a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h5 class="card-title mb-3">Riepilogo</h5>

                    <div class="mb-2">
                        <div class="text-muted small">Direzione</div>
                        <div class="fw-semibold">{{ $direction ?: '-' }}</div>
                    </div>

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

                    <div class="mb-2">
                        <div class="text-muted small">ID (RowKey)</div>
                        <div class="fw-semibold" style="word-break: break-all;">{{ $notification->fatturapa_notification_id ?? '-' }}</div>
                    </div>

                    <div class="mb-2">
                        <div class="text-muted small">File</div>
                        <div class="fw-semibold">{{ $notification->file_name ?: '-' }}</div>
                        <div class="text-muted small">Path: {{ $notification->file_path ?: '-' }}</div>
                    </div>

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
            <div class="card shadow-sm">
                <div class="card-body">
                    <h5 class="card-title mb-3">Dati (sanitizzati)</h5>
                    <div class="text-muted small mb-2">Le URL (es. SAS/URI) vengono mascherate.</div>
                    <pre class="bg-light border rounded p-2 mb-0" style="max-height: 520px; overflow:auto;">{{ json_encode($safeData ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
