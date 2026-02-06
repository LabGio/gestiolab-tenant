@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Modifica Abbonamento Cliente</h1>
        <a href="{{ route('customer-subscriptions.show', $customerSubscription) }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('customer-subscriptions.update', $customerSubscription, false) }}">
                @csrf
                @method('PUT')

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Cliente</label>
                        <select name="customer_id" class="form-select" required>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ (string)old('customer_id', $customerSubscription->customer_id) === (string)$c->id ? 'selected' : '' }}>{{ $c->company_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Piano</label>
                        <select name="subscription_id" class="form-select" required>
                            @foreach($subscriptions as $s)
                                <option value="{{ $s->id }}" {{ (string)old('subscription_id', $customerSubscription->subscription_id) === (string)$s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Data inizio</label>
                        <input type="text" id="start_date" name="start_date" class="form-control" value="{{ old('start_date', $customerSubscription->start_date?->toDateString()) }}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Data fine</label>
                        <input type="text" id="end_date" name="end_date" class="form-control" value="{{ old('end_date', $customerSubscription->end_date?->toDateString()) }}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Stato</label>
                        <select name="status" class="form-select" required>
                            @php
                                $labels = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'expired' => 'Scaduto'];
                            @endphp
                            @foreach($labels as $st => $label)
                                <option value="{{ $st }}" {{ old('status', $customerSubscription->status) === $st ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Ore (totali)</label>
                        <input type="number" name="monthly_hours" class="form-control" min="0" value="{{ old('monthly_hours', $customerSubscription->monthly_hours) }}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Residuo minuti</label>
                        <input type="number" name="remaining_minutes" class="form-control" value="{{ old('remaining_minutes', $customerSubscription->remaining_minutes) }}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Limite negativo (min)</label>
                        <input type="number" name="negative_minutes_limit" class="form-control" value="{{ old('negative_minutes_limit', $customerSubscription->negative_minutes_limit) }}" required>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Minuti differiti</label>
                        <input type="number" class="form-control" value="{{ $customerSubscription->deferred_minutes ?? 0 }}" readonly>
                        <div class="form-text">Extra non fatturati che verranno scalati al rinnovo.</div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Ore fuori abbonamento</label>
                        <select name="extra_billing_mode" class="form-select" required>
                            @php
                                $extraModes = [
                                    'invoice_immediate' => 'Fattura immediata (ore extra fatturate)',
                                    'defer_to_next_subscription' => 'Rimanda al rinnovo (scalate dal prossimo abbonamento)',
                                ];
                            @endphp
                            @foreach($extraModes as $k => $v)
                                <option value="{{ $k }}" {{ old('extra_billing_mode', $customerSubscription->extra_billing_mode ?? 'invoice_immediate') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Minuti residui a scadenza</label>
                        <select name="expiration_policy" class="form-select" required>
                            @php
                                $expPolicies = [
                                    'expire' => 'Decadono (expire)',
                                    'rollover' => 'Si trasferiscono (rollover)',
                                ];
                            @endphp
                            @foreach($expPolicies as $k => $v)
                                <option value="{{ $k }}" {{ old('expiration_policy', $customerSubscription->expiration_policy ?? 'expire') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Aggiorna</button>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @include('customer_subscriptions._form_scripts')
@endsection
