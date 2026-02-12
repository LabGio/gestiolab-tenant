@extends('layouts.app')

@section('title', 'FatturaPA - Dashboard')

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
@endphp

<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h1 class="mb-0"><i class="bi bi-cloud-arrow-up me-2"></i>FatturaPA</h1>
            <div class="text-muted">Gestione della fatturazione elettronica (ciclo attivo)</div>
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
            <a href="{{ route('fatturapa.notifications') }}" class="btn btn-outline-secondary">
                <i class="bi bi-bell me-1"></i> Notifiche
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Bozze</div>
                    <div class="fs-2 fw-bold">{{ $stats['draft'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Inviate</div>
                    <div class="fs-2 fw-bold">{{ $stats['sent'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Accettate</div>
                    <div class="fs-2 fw-bold">{{ $stats['accepted'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Rifiutate</div>
                    <div class="fs-2 fw-bold">{{ $stats['rejected'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Notifiche in sospeso</div>
                    <div class="fs-2 fw-bold">{{ $stats['pending_notifications'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <h5 class="mb-0">Fatture inviate di recente</h5>
                <a href="{{ route('fatturapa.list') }}" class="btn btn-sm btn-outline-secondary">Vedi tutte</a>
            </div>

            @if($recentInvoices->count())
                <div class="table-responsive mt-3">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Numero</th>
                                <th>Cliente</th>
                                <th>Inviata il</th>
                                <th>Stato</th>
                                <th style="width:1%;white-space:nowrap;">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentInvoices as $invoice)
                                <tr>
                                    <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                                    <td>{{ $invoice->customer->company_name ?? '-' }}</td>
                                    <td>{{ $invoice->fatturapa_sent_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        <span class="badge {{ $badgeClass($invoice->fatturapa_status) }}">
                                            {{ $invoice->fatturapa_status ? strtoupper($invoice->fatturapa_status) : 'N/D' }}
                                        </span>
                                    </td>
                                    <td>
                                        <a href="{{ route('fatturapa.show', $invoice) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-muted mt-3">Nessuna fattura inviata ancora.</div>
            @endif
        </div>
    </div>

    @if($pendingNotifications->count())
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0">Notifiche in sospeso</h5>
                    <a href="{{ route('fatturapa.notifications') }}" class="btn btn-sm btn-outline-secondary">Apri elenco</a>
                </div>

                <div class="list-group list-group-flush mt-2">
                    @foreach($pendingNotifications as $notification)
                        <a href="{{ route('fatturapa.notification-detail', $notification) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-start">
                            <div class="me-2">
                                <div class="fw-semibold">{{ $notification->description ?: 'Notifica' }}</div>
                                <div class="text-muted small">
                                    @if($notification->invoice)
                                        Fattura: {{ $notification->invoice->invoice_number }}
                                    @endif
                                    @if($notification->received_at)
                                        — {{ $notification->received_at->format('d/m/Y H:i') }}
                                    @endif
                                </div>
                            </div>
                            <span class="badge bg-warning text-dark">PENDING</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
