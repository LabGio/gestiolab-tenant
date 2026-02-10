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
            <form id="ticket-update-form" method="POST" action="{{ route('tickets.update', $ticket, true) }}">
                @csrf
                @method('PUT')

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Cliente</label>
                        <select id="customer_id" name="customer_id" class="form-select" required>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ (string)old('customer_id', $ticket->customer_id) === (string)$c->id ? 'selected' : '' }}>{{ $c->company_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Abbonamento cliente</label>
                        <select id="customer_subscription_id" name="customer_subscription_id" class="form-select"
                            data-selected="{{ old('customer_subscription_id', $ticket->customer_subscription_id) }}"
                            data-selected-label="{{ $ticket->customer_subscription_id ? ('#' . $ticket->customer_subscription_id . ' - ' . ($ticket->subscription?->subscription?->name ?? 'Abbonamento')) : '' }}">
                            <option value="" {{ old('customer_subscription_id', $ticket->customer_subscription_id) ? '' : 'selected' }}>Nessun abbonamento</option>
                            @foreach($customerSubscriptions as $cs)
                                <option value="{{ $cs->id }}" {{ (string)old('customer_subscription_id', $ticket->customer_subscription_id) === (string)$cs->id ? 'selected' : '' }}>
                                    #{{ $cs->id }} - {{ $cs->customer?->company_name }} - {{ $cs->subscription?->name }} (residuo: {{ $cs->remaining_minutes }} min)
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Richiesta</label>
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

@section('scripts')
<script>
    (function () {
        const customerSelect = document.getElementById('customer_id');
        const subscriptionSelect = document.getElementById('customer_subscription_id');
        if (!customerSelect || !subscriptionSelect) return;

        const endpointUrl = @json(route('tickets.active_subscriptions'));

        function setOptions(items, selectedId, selectedLabelFallback) {
            subscriptionSelect.innerHTML = '';

            const noneOption = document.createElement('option');
            noneOption.value = '';
            noneOption.textContent = 'Nessun abbonamento';
            subscriptionSelect.appendChild(noneOption);

            let hasSelected = !selectedId;

            for (const item of items) {
                const opt = document.createElement('option');
                opt.value = String(item.id);
                opt.textContent = item.label;
                if (selectedId && String(selectedId) === String(item.id)) {
                    opt.selected = true;
                    hasSelected = true;
                }
                subscriptionSelect.appendChild(opt);
            }

            // Se il ticket aveva un abbonamento non più attivo, mantienilo selezionabile.
            if (selectedId && !hasSelected) {
                const opt = document.createElement('option');
                opt.value = String(selectedId);
                opt.textContent = selectedLabelFallback || ('#' + selectedId + ' - Abbonamento selezionato (non attivo)');
                opt.selected = true;
                subscriptionSelect.appendChild(opt);
            }
        }

        async function loadSubscriptions() {
            const customerId = customerSelect.value;
            const selectedId = subscriptionSelect.getAttribute('data-selected') || '';
            const selectedLabelFallback = subscriptionSelect.getAttribute('data-selected-label') || '';

            setOptions([], '', '');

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
                setOptions(items, selectedId, selectedLabelFallback);
            } catch (e) {
                setOptions([], selectedId, selectedLabelFallback);
            } finally {
                subscriptionSelect.disabled = false;
            }
        }

        customerSelect.addEventListener('change', function () {
            subscriptionSelect.setAttribute('data-selected', '');
            subscriptionSelect.setAttribute('data-selected-label', '');
            loadSubscriptions();
        });

        if (customerSelect.value) {
            loadSubscriptions();
        }
    })();
</script>
@endsection
