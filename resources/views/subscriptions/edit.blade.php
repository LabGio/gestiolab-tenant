@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Modifica Abbonamento</h1>
        <a href="{{ route('subscriptions.index') }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('subscriptions.update', $subscription) }}">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label class="form-label">Nome</label>
                    <input name="name" class="form-control" value="{{ old('name', $subscription->name) }}" required>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Ore (totali)</label>
                        <input type="number" name="monthly_hours" class="form-control" min="0" value="{{ old('monthly_hours', $subscription->monthly_hours) }}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Costo orario</label>
                        <input type="number" name="hourly_rate" class="form-control" min="0" step="0.01" value="{{ old('hourly_rate', $subscription->hourly_rate ?? 40) }}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Prezzo totale (opzionale)</label>
                        <input type="number" name="price" class="form-control" min="0" step="0.01" value="{{ old('price', $subscription->price) }}">
                        <div class="form-text">Se vuoto: ore × costo orario.</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Durata (mesi)</label>
                        <input type="number" name="duration_months" class="form-control" min="1" value="{{ old('duration_months', $subscription->duration_months) }}" required>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', $subscription->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>

                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check2"></i> Aggiorna
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
