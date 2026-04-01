@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Modifica Abbonamento Cliente</h1>
        <a href="{{ route('customer-subscriptions.show', $customerSubscription) }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('customer-subscriptions.update', $customerSubscription, true) }}">
                @csrf
                @method('PUT')

                @php
                    $flatRateType = \App\Models\Subscription::TYPE_FLAT_RATE;
                @endphp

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
                        <select name="subscription_id" id="subscription_id" class="form-select" required>
                            @foreach($subscriptions as $s)
                                <option
                                    value="{{ $s->id }}"
                                    data-type="{{ $s->type ?? \App\Models\Subscription::TYPE_HOURLY }}"
                                    {{ (string)old('subscription_id', $customerSubscription->subscription_id) === (string)$s->id ? 'selected' : '' }}
                                >
                                    {{ $s->name }} - {{ $s->type_label }}
                                </option>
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
                    <div class="col-md-4 mb-3 hour-config-field">
                        <label class="form-label">Ore (totali)</label>
                        <input type="number" id="monthly_hours" name="monthly_hours" class="form-control" min="0" value="{{ old('monthly_hours', $customerSubscription->monthly_hours) }}">
                    </div>
                    <div class="col-md-4 mb-3 hour-config-field">
                        <label class="form-label">Residuo ore</label>
                        <input type="number" id="remaining_hours" name="remaining_hours" step="0.5" class="form-control" value="{{ old('remaining_hours', $customerSubscription->remaining_minutes !== null ? number_format($customerSubscription->remaining_minutes / 60, 1, '.', '') : null) }}">
                        <div class="form-text">Accetta anche le mezze ore, es. 1.5.</div>
                    </div>
                    <div class="col-md-4 mb-3 hour-config-field">
                        <label class="form-label">Limite negativo (min)</label>
                        <input type="number" id="negative_minutes_limit" name="negative_minutes_limit" class="form-control" value="{{ old('negative_minutes_limit', $customerSubscription->negative_minutes_limit) }}">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3 hour-config-field">
                        <label class="form-label">Minuti differiti</label>
                        <input type="number" class="form-control" value="{{ $customerSubscription->deferred_minutes ?? 0 }}" readonly>
                        <div class="form-text">Extra non fatturati che verranno scalati al rinnovo.</div>
                    </div>
                    <div class="col-md-4 mb-3 hour-config-field">
                        <label class="form-label">Ore fuori abbonamento</label>
                        <select name="extra_billing_mode" id="extra_billing_mode" class="form-select">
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
                    <div class="col-md-4 mb-3 hour-config-field">
                        <label class="form-label">Minuti residui a scadenza</label>
                        <select name="expiration_policy" id="expiration_policy" class="form-select">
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

                <div class="alert alert-info d-none" id="flat_rate_notice">
                    Questo abbonamento cliente è forfettario: i campi di consumo ore non vengono utilizzati.
                </div>

                <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Aggiorna</button>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @include('customer_subscriptions._form_scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const planSelect = document.getElementById('subscription_id');
            const flatRateNotice = document.getElementById('flat_rate_notice');
            const managedFields = [
                document.getElementById('monthly_hours'),
                document.getElementById('remaining_hours'),
                document.getElementById('negative_minutes_limit'),
                document.getElementById('extra_billing_mode'),
                document.getElementById('expiration_policy'),
            ].filter(Boolean);
            const wrappers = Array.from(document.querySelectorAll('.hour-config-field'));

            if (!planSelect || !flatRateNotice || managedFields.length === 0) {
                return;
            }

            const sync = function () {
                const selected = planSelect.options[planSelect.selectedIndex];
                const isFlatRate = selected && selected.dataset.type === '{{ $flatRateType }}';

                wrappers.forEach(function (wrapper) {
                    wrapper.classList.toggle('d-none', !!isFlatRate);
                });

                managedFields.forEach(function (field) {
                    field.disabled = !!isFlatRate;
                });

                flatRateNotice.classList.toggle('d-none', !isFlatRate);
            };

            sync();
            planSelect.addEventListener('change', sync);
        });
    </script>
@endsection
