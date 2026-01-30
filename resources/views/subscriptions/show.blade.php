@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Dettaglio Abbonamento</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('subscriptions.edit', $subscription) }}" class="btn btn-warning">Modifica</a>
            <a href="{{ route('subscriptions.index') }}" class="btn btn-secondary">Indietro</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h5 class="card-title">{{ $subscription->name }}</h5>
            <div class="row">
                <div class="col-md-3"><strong>Ore/mese:</strong> {{ $subscription->monthly_hours }}</div>
                <div class="col-md-3"><strong>Prezzo:</strong> {{ number_format((float) $subscription->price, 2, ',', '.') }}</div>
                <div class="col-md-3"><strong>Durata:</strong> {{ $subscription->duration_months }} mesi</div>
                <div class="col-md-3"><strong>Attivo:</strong> {{ $subscription->is_active ? 'Sì' : 'No' }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
