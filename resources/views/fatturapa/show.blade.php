@extends('layouts.app')

@section('title', 'FatturaPA - Dettaglio invio')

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
                <span>Dettaglio invio</span>
            </div>
            <h1 class="mb-0">{{ $invoice->invoice_number }}</h1>
            <div class="text-muted">{{ $invoice->customer->company_name ?? '-' }}</div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-outline-secondary">
                <i class="bi bi-receipt me-1"></i> Apri fattura
            </a>

            @if(!$invoice->isSentToFatturapa())
                @if((bool) config('features.fatturapa_send'))
                    <a href="{{ route('fatturapa.send-form', $invoice) }}" class="btn btn-primary">
                        <i class="bi bi-send me-1"></i> Invia
                    </a>
                @endif
            @endif

            @if($invoice->isSentToFatturapa())
                <form method="POST" action="{{ route('fatturapa.check-status', $invoice) }}">
                    @csrf
                    <button class="btn btn-outline-primary" type="submit">
                        <i class="bi bi-arrow-repeat me-1"></i> Aggiorna stato
                    </button>
                </form>
                <a href="{{ route('fatturapa.download-xml', $invoice) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-code me-1"></i> XML
                </a>
                <a href="{{ route('fatturapa.download-receipt', $invoice) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-text me-1"></i> Ricevuta
                </a>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-3">Stato</h5>

                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="badge {{ $badgeClass($invoice->fatturapa_status) }}">
                            {{ $statusLabels[$invoice->fatturapa_status] ?? strtoupper((string) $invoice->fatturapa_status) }}
                        </span>
                        @if($invoice->fatturapa_sent_at)
                            <span class="text-muted small">Inviata il {{ $invoice->fatturapa_sent_at->format('d/m/Y H:i') }}</span>
                        @endif
                    </div>

                    @if($invoice->fatturapa_key)
                        <div class="mb-2">
                            <div class="text-muted small">Chiave FatturaPA</div>
                            <div class="font-monospace">{{ $invoice->fatturapa_key }}</div>
                        </div>
                    @endif

                    @if($invoice->fatturapa_accepted_at)
                        <div class="mb-2">
                            <div class="text-muted small">Accettata il</div>
                            <div class="fw-semibold">{{ $invoice->fatturapa_accepted_at->format('d/m/Y H:i') }}</div>
                        </div>
                    @endif

                    @if(!empty($invoice->fatturapa_error_message))
                        <div class="alert alert-danger mb-0">
                            <div class="fw-semibold">Errore</div>
                            <div>{{ $invoice->fatturapa_error_message }}</div>
                        </div>
                    @endif
                 </div>
             </div>
         </div>

         <div class="col-12 col-lg-6">
             <div class="card">
                 <div class="card-body">
                     <h5 class="card-title mb-3">Notifiche</h5>

                     @if($notifications->count())
                         <div class="table-responsive">
                             <table class="table table-sm table-striped align-middle mb-0">
                                 <thead>
                                     <tr>
                                         <th>Descrizione</th>
                                         <th style="width: 120px;">Stato</th>
                                         <th style="width: 160px;">Ricevuta</th>
                                         <th style="width: 1%; white-space: nowrap;">Azioni</th>
                                     </tr>
                                 </thead>
                                 <tbody>
                                     @foreach($notifications as $n)
                                         <tr>
                                             <td>
                                                 <div class="fw-semibold">{{ $n->notification_type ?: 'Notifica' }}</div>
                                                 <div class="text-muted small">{{ $n->description ?: '-' }}</div>
                                             </td>
                                             <td>
                                                 <span class="badge {{ $n->status === 'pending' ? 'bg-warning text-dark' : ($n->status === 'processed' ? 'bg-success' : 'bg-secondary') }}">
                                                     {{ strtoupper($n->status) }}
                                                 </span>
                                             </td>
                                             <td>{{ $n->received_at?->format('d/m/Y H:i') ?? '-' }}</td>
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
                     @else
                         <div class="text-muted">Nessuna notifica associata a questa fattura.</div>
                     @endif

                     @if(!empty($poolData))
                         <hr>
                         <div class="text-muted small mb-1">Pool (debug)</div>
                         <pre class="bg-light border rounded p-2 mb-0" style="max-height: 220px; overflow:auto;">{{ json_encode($poolData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                     @endif
                 </div>
             </div>
         </div>
     </div>
</div>
@endsection
