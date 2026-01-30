@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Dettaglio Abbonamento Cliente</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('customer-subscriptions.edit', $customerSubscription) }}" class="btn btn-warning">Modifica</a>
            <a href="{{ route('customer-subscriptions.index', ['customer_id' => $customerSubscription->customer_id]) }}" class="btn btn-secondary">Indietro</a>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8">
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title">{{ $customerSubscription->customer?->company_name }}</h5>
                    <p class="mb-1"><strong>Piano:</strong> {{ $customerSubscription->subscription?->name }}</p>
                    <p class="mb-1"><strong>Periodo:</strong> {{ $customerSubscription->start_date?->format('d/m/Y') }} - {{ $customerSubscription->end_date?->format('d/m/Y') }}</p>
                    <p class="mb-1"><strong>Ore/mese:</strong> {{ $customerSubscription->monthly_hours }}</p>
                    <p class="mb-1"><strong>Residuo:</strong> {{ $customerSubscription->remaining_minutes }} min</p>
                    <p class="mb-1"><strong>Limite negativo:</strong> {{ $customerSubscription->negative_minutes_limit }} min</p>
                    @php
                        $statusLabel = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'expired' => 'Scaduto'][$customerSubscription->status] ?? $customerSubscription->status;
                    @endphp
                    <p class="mb-0"><strong>Stato:</strong> {{ $statusLabel }}</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title">Azioni rapide</h5>
                    <form method="POST" action="{{ route('customer-subscriptions.invoice.store', $customerSubscription) }}" class="mb-2">
                        @csrf
                        <button type="submit" class="btn btn-success w-100">
                            <i class="bi bi-receipt"></i> Fattura quota abbonamento
                        </button>
                    </form>
                    <a class="btn btn-primary w-100" href="{{ route('tickets.create', ['customer_id' => $customerSubscription->customer_id]) }}">
                        <i class="bi bi-ticket-perforated"></i> Nuovo Ticket
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Ticket collegati</h5>
            @if($customerSubscription->tickets->isEmpty())
                <p class="mb-0">Nessun ticket collegato.</p>
            @else
                <table class="table table-striped mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Titolo</th>
                            <th>Stato</th>
                            <th class="text-end">Min lavorati</th>
                            <th class="text-end">Min extra</th>
                            <th class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($customerSubscription->tickets as $t)
                            <tr>
                                <td>{{ $t->id }}</td>
                                <td>{{ $t->title }}</td>
                                <td>{{ $t->status }}</td>
                                <td class="text-end">{{ $t->worked_minutes }}</td>
                                <td class="text-end">{{ $t->extra_minutes }}</td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('tickets.show', $t) }}">Apri</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-body">
            <h5 class="card-title">Fatture collegate</h5>
            @php
                $linkedInvoices = $customerSubscription->invoices?->sortByDesc('id') ?? collect();
            @endphp

            @if($linkedInvoices->isEmpty())
                <p class="mb-0">Nessuna fattura collegata.</p>
            @else
                <table class="table table-striped mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Numero</th>
                            <th>Data</th>
                            <th class="text-end">Totale</th>
                            <th>Stato</th>
                            <th class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($linkedInvoices as $inv)
                            <tr>
                                <td>{{ $inv->id }}</td>
                                <td>{{ $inv->invoice_number ?? '—' }}</td>
                                <td>{{ $inv->invoice_date?->format('d/m/Y') }}</td>
                                <td class="text-end">{{ number_format((float)$inv->total, 2, ',', '.') }}</td>
                                <td>{{ $inv->status }}</td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('invoices.show', $inv) }}">Apri</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>
@endsection
