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
        <h1>Nuovo Ticket</h1>
        <a href="{{ route('tickets.index') }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('tickets.store', [], false) }}">
                @csrf

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Cliente</label>
                        <select name="customer_id" class="form-select" required>
                            <option value="">Seleziona...</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ (string)old('customer_id', $prefillCustomerId) === (string)$c->id ? 'selected' : '' }}>{{ $c->company_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Abbonamento cliente</label>
                        <select name="customer_subscription_id" class="form-select" required>
                            <option value="">Seleziona...</option>
                            @foreach($customerSubscriptions as $cs)
                                <option value="{{ $cs->id }}" {{ (string)old('customer_subscription_id') === (string)$cs->id ? 'selected' : '' }}>
                                    #{{ $cs->id }} - {{ $cs->customer?->company_name }} - {{ $cs->subscription?->name }} (residuo: {{ $cs->remaining_minutes }} min)
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Suggerimento: filtra prima per cliente e poi seleziona l'abbonamento corretto.</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Titolo</label>
                    <input name="title" class="form-control" value="{{ old('title') }}" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Descrizione</label>
                    <textarea name="description" class="form-control" rows="4">{{ old('description') }}</textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">Stato</label>
                    <select name="status" class="form-select">
                        @foreach(['open','in_progress','closed'] as $st)
                                <option value="{{ $st }}" {{ old('status', 'open') === $st ? 'selected' : '' }}>{{ $ticketStatusLabels[$st] ?? $st }}</option>
                        @endforeach
                    </select>
                </div>

                <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Salva</button>
            </form>
        </div>
    </div>
</div>
@endsection
