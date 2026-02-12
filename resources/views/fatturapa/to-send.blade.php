@extends('layouts.app')

@section('title', 'FatturaPA - Da inviare')

@section('content')
@php
    $invoiceStatuses = [
        'draft' => 'Bozza',
        'sent' => 'Inviata',
        'paid' => 'Pagata',
    ];

    $invoiceStatusColor = [
        'draft' => 'text-warning',
        'sent' => 'text-primary',
        'paid' => 'text-success',
    ];
@endphp

<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('fatturapa.dashboard') }}" class="text-decoration-none">FatturaPA</a>
                <span class="mx-1">/</span>
                <span>Da inviare</span>
            </div>
            <h1 class="mb-0">Da inviare</h1>
            <div class="text-muted">Fatture non ancora inviate a FatturaPA</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('fatturapa.list') }}" class="btn btn-outline-primary">
                <i class="bi bi-list-check me-1"></i> Inviate
            </a>
            <a href="{{ route('fatturapa.notifications') }}" class="btn btn-outline-secondary">
                <i class="bi bi-bell me-1"></i> Notifiche
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('fatturapa.to-send') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label mb-1">Cerca</label>
                    <input type="search" name="search" class="form-control" placeholder="Numero fattura o cliente" value="{{ request('search') }}">
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label mb-1">Stato fattura</label>
                    <select name="invoice_status" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($invoiceStatuses as $key => $label)
                            <option value="{{ $key }}" {{ (string) request('invoice_status') === (string) $key ? 'selected' : '' }}>{{ $label }}</option>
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
                    <a class="btn btn-outline-secondary" href="{{ route('fatturapa.to-send') }}">Reset</a>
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
                                <th style="width: 130px;">Data</th>
                                <th style="width: 110px;">Stato</th>
                                <th class="text-end" style="width: 140px;">Totale</th>
                                <th style="width: 1%; white-space: nowrap;">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoices as $invoice)
                                <tr>
                                    <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                                    <td>{{ $invoice->customer->company_name ?? '-' }}</td>
                                    <td>{{ $invoice->invoice_date?->format('d/m/Y') ?? '-' }}</td>
                                    <td>
                                        <i class="bi bi-circle-fill me-1 {{ $invoiceStatusColor[$invoice->status] ?? 'text-secondary' }}" style="font-size: .55rem; vertical-align: middle;"></i>
                                        {{ $invoiceStatuses[$invoice->status] ?? $invoice->status }}
                                        @if(!empty($invoice->fatturapa_error_message))
                                            <div class="text-danger small">Errore invio</div>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold">€ {{ number_format($invoice->total ?? 0, 2, ',', '.') }}</td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-sm btn-outline-secondary" title="Apri fattura">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            @if((bool) config('features.fatturapa_send'))
                                                <a href="{{ route('fatturapa.send-form', $invoice) }}" class="btn btn-sm btn-primary" title="Invia a FatturaPA">
                                                    <i class="bi bi-send"></i>
                                                </a>
                                            @endif
                                            <a href="{{ route('invoices.generate_xml', $invoice) }}" class="btn btn-sm btn-outline-primary" title="Genera XML (preview)">
                                                <i class="bi bi-file-earmark-code"></i>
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
                <div class="text-muted">Nessuna fattura da inviare trovata con i filtri selezionati.</div>
            @endif
        </div>
    </div>
</div>
@endsection
