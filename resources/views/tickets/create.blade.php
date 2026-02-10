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
            <form method="POST" action="{{ route('tickets.store') }}">
                @csrf

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Cliente</label>
                        <select id="customer_id" name="customer_id" class="form-select" required>
                            <option value="">Seleziona...</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ (string)old('customer_id', $prefillCustomerId) === (string)$c->id ? 'selected' : '' }}>{{ $c->company_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Abbonamento cliente</label>
                        <select id="customer_subscription_id" name="customer_subscription_id" class="form-select" data-selected="{{ old('customer_subscription_id') }}">
                            <option value="">Nessun abbonamento</option>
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
                    <label class="form-label">Richiesta</label>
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

@section('scripts')
<script>
    (function () {
        const customerSelect = document.getElementById('customer_id');
        const subscriptionSelect = document.getElementById('customer_subscription_id');
        if (!customerSelect || !subscriptionSelect) return;

        const endpointUrl = @json(route('tickets.active_subscriptions'));

        function setOptions(items, selectedId) {
            subscriptionSelect.innerHTML = '';

            const noneOption = document.createElement('option');
            noneOption.value = '';
            noneOption.textContent = 'Nessun abbonamento';
            subscriptionSelect.appendChild(noneOption);

            for (const item of items) {
                const opt = document.createElement('option');
                opt.value = String(item.id);
                opt.textContent = item.label;
                if (selectedId && String(selectedId) === String(item.id)) {
                    opt.selected = true;
                }
                subscriptionSelect.appendChild(opt);
            }
        }

        async function loadSubscriptions() {
            const customerId = customerSelect.value;
            const selectedId = subscriptionSelect.getAttribute('data-selected') || '';

            setOptions([], '');

            if (!customerId) {
                return;
            }

            subscriptionSelect.disabled = true;

            try {
                const url = new URL(endpointUrl, window.location.origin);
                url.searchParams.set('customer_id', customerId);

                const resp = await fetch(url.toString(), {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });

                if (!resp.ok) {
                    throw new Error('HTTP ' + resp.status);
                }

                const json = await resp.json();
                const items = Array.isArray(json?.data) ? json.data : [];
                setOptions(items, selectedId);
            } catch (e) {
                setOptions([], '');
            } finally {
                subscriptionSelect.disabled = false;
            }
        }

        customerSelect.addEventListener('change', function () {
            subscriptionSelect.setAttribute('data-selected', '');
            loadSubscriptions();
        });

        // Load on page load if customer already selected (old() / prefill)
        if (customerSelect.value) {
            loadSubscriptions();
        }
    })();
</script>
@endsection
