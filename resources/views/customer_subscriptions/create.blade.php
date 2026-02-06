@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Nuovo Abbonamento Cliente</h1>
        <a href="{{ route('customer-subscriptions.index') }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('customer-subscriptions.store', [], false) }}">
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
                        <label class="form-label">Piano</label>
                        <select name="subscription_id" class="form-select" required>
                            <option value="">Seleziona...</option>
                            @foreach($subscriptions as $s)
                                <option value="{{ $s->id }}" {{ (string)old('subscription_id') === (string)$s->id ? 'selected' : '' }}>
                                    {{ $s->name }} ({{ $s->monthly_hours }}h, €{{ number_format((float)($s->hourly_rate ?? 0), 2, ',', '.') }}/h, {{ $s->duration_months }} mesi)
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Data inizio</label>
                        <input type="text" id="start_date" name="start_date" class="form-control" value="{{ old('start_date', now()->toDateString()) }}" required>
                        <div class="form-text">La data fine viene calcolata dalla durata del piano.</div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Ore (override)</label>
                        <input type="number" name="monthly_hours" class="form-control" min="0" value="{{ old('monthly_hours') }}">
                        <div class="form-text">Ore totali del pacchetto per questo cliente.</div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Residuo minuti (override)</label>
                        <input type="number" name="remaining_minutes" class="form-control" value="{{ old('remaining_minutes') }}">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Limite negativo (min)</label>
                        <input type="number" name="negative_minutes_limit" class="form-control" value="{{ old('negative_minutes_limit', -120) }}">
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Ore fuori abbonamento</label>
                        <select name="extra_billing_mode" class="form-select">
                            @php
                                $extraModes = [
                                    'invoice_immediate' => 'Fattura immediata (ore extra fatturate)',
                                    'defer_to_next_subscription' => 'Rimanda al rinnovo (scalate dal prossimo abbonamento)',
                                ];
                            @endphp
                            @foreach($extraModes as $k => $v)
                                <option value="{{ $k }}" {{ old('extra_billing_mode', 'invoice_immediate') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Minuti residui a scadenza</label>
                        <select name="expiration_policy" class="form-select">
                            @php
                                $expPolicies = [
                                    'expire' => 'Decadono (expire)',
                                    'rollover' => 'Si trasferiscono (rollover)',
                                ];
                            @endphp
                            @foreach($expPolicies as $k => $v)
                                <option value="{{ $k }}" {{ old('expiration_policy', 'expire') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Stato</label>
                        <select name="status" class="form-select">
                            @php
                                $labels = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'expired' => 'Scaduto'];
                            @endphp
                            @foreach($labels as $k => $v)
                                <option value="{{ $k }}" {{ old('status', 'active') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Salva</button>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @include('customer_subscriptions._form_scripts')
@endsection
