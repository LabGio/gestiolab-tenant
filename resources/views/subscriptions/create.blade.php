@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Nuovo Abbonamento</h1>
        <a href="{{ route('subscriptions.index') }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('subscriptions.store') }}">
                @csrf

                @php
                    $selectedType = old('type', \App\Models\Subscription::TYPE_HOURLY);
                @endphp

                <div class="mb-3">
                    <label class="form-label">Nome</label>
                    <input name="name" class="form-control" value="{{ old('name') }}" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Tipo abbonamento</label>
                    <select name="type" id="subscription_type" class="form-select" required>
                        @foreach($typeOptions as $value => $label)
                            <option value="{{ $value }}" {{ $selectedType === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">A scalare = consumo ore; forfettario = quota fissa senza scalare ore.</div>
                </div>

                <div class="row" id="hour_based_fields">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Ore (totali)</label>
                        <input type="number" id="monthly_hours" name="monthly_hours" class="form-control" min="0" value="{{ old('monthly_hours', 0) }}">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Costo orario</label>
                        <input type="number" id="hourly_rate" name="hourly_rate" class="form-control" min="0" step="0.01" value="{{ old('hourly_rate', 40) }}">
                        <div class="form-text">Default consigliato: 40.00</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Prezzo totale (opzionale)</label>
                        <input type="number" name="price" class="form-control" id="price" min="0" step="0.01" value="{{ old('price') }}">
                        <div class="form-text" id="price_help">Se vuoto: ore × costo orario.</div>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Durata (mesi)</label>
                        <input type="number" name="duration_months" class="form-control" min="1" value="{{ old('duration_months', 12) }}" required>
                        <div class="form-text">Tipico: 12 mesi (validità annuale).</div>
                    </div>
                </div>

                <div class="alert alert-info d-none" id="flat_rate_notice">
                    L'abbonamento forfettario fattura solo una quota fissa e non gestisce pacchetti ore o residui minuti.
                </div>

                <div class="form-check mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', 1) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>

                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check2"></i> Salva
                </button>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const typeSelect = document.getElementById('subscription_type');
        const hourFields = document.getElementById('hour_based_fields');
        const monthlyHours = document.getElementById('monthly_hours');
        const hourlyRate = document.getElementById('hourly_rate');
        const priceHelp = document.getElementById('price_help');
        const flatRateNotice = document.getElementById('flat_rate_notice');

        if (!typeSelect || !hourFields || !monthlyHours || !hourlyRate || !priceHelp || !flatRateNotice) {
            return;
        }

        const sync = function () {
            const isFlatRate = typeSelect.value === '{{ \App\Models\Subscription::TYPE_FLAT_RATE }}';

            hourFields.classList.toggle('d-none', isFlatRate);
            monthlyHours.disabled = isFlatRate;
            hourlyRate.disabled = isFlatRate;
            monthlyHours.required = !isFlatRate;
            hourlyRate.required = !isFlatRate;
            priceHelp.textContent = isFlatRate
                ? 'Obbligatorio: importo fisso del servizio forfettario.'
                : 'Se vuoto: ore × costo orario.';
            flatRateNotice.classList.toggle('d-none', !isFlatRate);
        };

        sync();
        typeSelect.addEventListener('change', sync);
    });
</script>
@endsection
