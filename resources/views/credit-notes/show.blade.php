@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Nota di Credito</h1>

    @php
        $status_it = [
            'draft' => 'Bozza',
            'issued' => 'Emessa',
        ];
    @endphp

    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Nota di Credito {{ $creditNote->credit_note_number ? '#'.$creditNote->credit_note_number : '#'.$creditNote->id }}</h5>
            <p class="card-text"><strong>Numero:</strong> {{ $creditNote->credit_note_number }}</p>
            @if(!empty($creditNote->invoice_id))
                <p class="card-text"><strong>Da fattura:</strong>
                    <a href="{{ route('invoices.show', $creditNote->invoice_id) }}">
                        {{ optional($creditNote->invoice)->invoice_number ?: ('#' . $creditNote->invoice_id) }}
                    </a>
                </p>
            @endif
            <p class="card-text"><strong>Cliente:</strong> {{ $creditNote->customer->company_name }}</p>
            <p class="card-text"><strong>Data:</strong> {{ $creditNote->credit_note_date ? $creditNote->credit_note_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>Totale:</strong>
                <span style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($creditNote->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$creditNote->status] ?? $creditNote->status }}</p>
            @if($creditNote->refund_method || $creditNote->refund_date || $creditNote->refund_reference)
                <p class="card-text">
                    <strong>Dati rimborso:</strong>
                    @if($creditNote->refund_method)Modalità: {{ $creditNote->refund_method }}@endif
                    @if($creditNote->refund_date){{ $creditNote->refund_method ? ' — ' : '' }}Data: {{ $creditNote->refund_date->format('d/m/Y') }}@endif
                    @if($creditNote->refund_reference){{ ($creditNote->refund_method || $creditNote->refund_date) ? ' — ' : '' }}Riferimento: {{ $creditNote->refund_reference }}@endif
                </p>
            @endif
            @if(!empty($creditNote->notes))
                <p class="card-text"><strong>Note:</strong> {!! nl2br(e($creditNote->notes)) !!}</p>
            @endif
        </div>
    </div>

    <h3 class="mt-4">Elementi</h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Prodotto</th>
                <th>Quantità</th>
                <th>Prezzo</th>
                <th>Subtotale</th>
            </tr>
        </thead>
        <tbody>
            @foreach($creditNote->items as $item)
            <tr>
                <td>{{ $item->product->name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <h3 class="mt-4" id="fatturapa">FatturaPA</h3>
    @php
        $fatturapaBadgeClass = function (?string $status): string {
            return match ($status) {
                'sent' => 'bg-primary',
                'accepted' => 'bg-success',
                'rejected' => 'bg-danger',
                'notified' => 'bg-info text-dark',
                'error' => 'bg-danger',
                default => 'bg-secondary',
            };
        };

        $fatturapaStatusLabels = [
            'draft' => 'Bozza',
            'sent' => 'Inviata',
            'accepted' => 'Accettata',
            'rejected' => 'Rifiutata',
            'notified' => 'Notificata',
            'error' => 'Errore',
        ];
    @endphp

    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <div class="fw-semibold">Stato invio</div>
                    <div class="text-muted small">Gestione FatturaPA (ciclo attivo)</div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('notifications.index', ['credit_note_id' => $creditNote->id]) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-bell me-1"></i> Notifiche SDI
                    </a>
                    @if(!$creditNote->isSentToFatturapa())
                        @if((bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send'))
                            <form method="POST" action="{{ route('fatturapa.credit-notes.send', $creditNote) }}" onsubmit="return confirm('Inviare la nota di credito a FatturaPA?')">
                                @csrf
                                <button class="btn btn-sm btn-primary" type="submit">
                                    <i class="bi bi-send me-1"></i> Invia a FatturaPA
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('credit-notes.generate_xml', $creditNote) }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-file-earmark-code me-1"></i> Genera XML (preview)
                        </a>
                    @else
                        <form method="POST" action="{{ route('fatturapa.credit-notes.check-status', $creditNote) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-primary" type="submit">
                                <i class="bi bi-arrow-repeat me-1"></i> Aggiorna stato
                            </button>
                        </form>
                        <a href="{{ route('fatturapa.credit-notes.download-xml', $creditNote) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-file-earmark-code me-1"></i> XML inviato
                        </a>
                        <a href="{{ route('fatturapa.credit-notes.download-receipt', $creditNote) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-file-earmark-text me-1"></i> Ricevuta
                        </a>
                    @endif
                </div>
            </div>

            <hr>

            <div class="row g-3">
                <div class="col-12 col-lg-6">
                    @if(!$creditNote->isSentToFatturapa() && !(bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send'))
                        <div class="alert alert-warning">
                            <div class="fw-semibold">Invio a FatturaPA disabilitato</div>
                            <div class="small mb-0">Puoi comunque generare l’XML in preview.</div>
                        </div>
                    @endif

                    <div class="mb-2">
                        <div class="text-muted small">Stato FatturaPA</div>
                        @if($creditNote->isSentToFatturapa())
                            @php $fpaStatus = $creditNote->fatturapa_status ?: 'sent'; @endphp
                            <span class="badge {{ $fatturapaBadgeClass($fpaStatus) }}">
                                {{ $fatturapaStatusLabels[$fpaStatus] ?? strtoupper((string) $fpaStatus) }}
                            </span>
                        @else
                            <span class="badge bg-secondary">Da inviare</span>
                        @endif
                    </div>

                    @if($creditNote->fatturapa_key)
                        <div class="mb-2">
                            <div class="text-muted small">Chiave FatturaPA</div>
                            <div class="font-monospace">{{ $creditNote->fatturapa_key }}</div>
                        </div>
                    @endif

                    <div class="row g-2">
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Inviata il</div>
                            <div class="fw-semibold">{{ $creditNote->fatturapa_sent_at?->format('d/m/Y H:i') ?? '-' }}</div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Accettata il</div>
                            <div class="fw-semibold">{{ $creditNote->fatturapa_accepted_at?->format('d/m/Y H:i') ?? '-' }}</div>
                        </div>
                    </div>

                    @if(!empty($creditNote->fatturapa_error_message))
                        <div class="alert alert-danger mt-3 mb-0">
                            <div class="fw-semibold">Errore invio / stato</div>
                            <div>{{ $creditNote->fatturapa_error_message }}</div>
                        </div>
                    @endif
                </div>

                <div class="col-12 col-lg-6">
                    <div class="text-muted">Le notifiche SDI possono essere filtrate per questa nota di credito tramite il pulsante “Notifiche SDI”.</div>
                </div>
            </div>
        </div>
    </div>

    <a href="{{ route('credit-notes.edit', $creditNote) }}" class="btn btn-warning mt-3">Modifica</a>
    <a href="{{ route('credit-notes.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('credit-notes.pdf', $creditNote) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
</div>
@endsection
