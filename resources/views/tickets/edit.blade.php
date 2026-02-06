@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $ticketStatusLabels = [
            'open' => 'Aperto',
            'in_progress' => 'In lavorazione',
            'closed' => 'Chiuso',
        ];
    @endphp

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Modifica Ticket</h1>
        <a href="{{ route('tickets.show', $ticket) }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form id="ticket-update-form" method="POST" action="{{ route('tickets.update', $ticket, false) }}">
                @csrf
                @method('PUT')

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Cliente</label>
                        <select name="customer_id" class="form-select" required>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ (string)old('customer_id', $ticket->customer_id) === (string)$c->id ? 'selected' : '' }}>{{ $c->company_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Abbonamento cliente</label>
                        <select name="customer_subscription_id" class="form-select">
                            <option value="" {{ old('customer_subscription_id', $ticket->customer_subscription_id) ? '' : 'selected' }}>Nessun abbonamento</option>
                            @foreach($customerSubscriptions as $cs)
                                <option value="{{ $cs->id }}" {{ (string)old('customer_subscription_id', $ticket->customer_subscription_id) === (string)$cs->id ? 'selected' : '' }}>
                                    #{{ $cs->id }} - {{ $cs->customer?->company_name }} - {{ $cs->subscription?->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Titolo</label>
                    <input name="title" class="form-control" value="{{ old('title', $ticket->title) }}" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Descrizione</label>
                    <textarea name="description" class="form-control" rows="4">{{ old('description', $ticket->description) }}</textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">Stato</label>
                    <select name="status" class="form-select" required>
                        @foreach(['open','in_progress','closed'] as $st)
                            <option value="{{ $st }}" {{ old('status', $ticket->status) === $st ? 'selected' : '' }}>{{ $ticketStatusLabels[$st] ?? $st }}</option>
                        @endforeach
                    </select>
                </div>
            </form>

            @if(!$ticket->invoice_id)
                <form id="ticket-close-invoice-form" method="POST" action="{{ route('tickets.close_and_invoice', $ticket) }}" class="d-none">
                    @csrf
                </form>
            @endif

            <div class="d-flex" style="gap: .5rem; flex-wrap: wrap;">
                <button class="btn btn-primary" type="submit" form="ticket-update-form">
                    <i class="bi bi-check2"></i> Aggiorna
                </button>

                @if(!$ticket->invoice_id)
                    <button class="btn btn-success" type="submit" form="ticket-close-invoice-form" onclick="return confirm('Chiudere il ticket e creare la fattura?')">
                        <i class="bi bi-receipt"></i> Chiudi + Crea fattura
                    </button>
                @else
                    <a class="btn btn-outline-success" href="{{ route('invoices.show', $ticket->invoice_id) }}">
                        <i class="bi bi-receipt"></i> Apri fattura
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
