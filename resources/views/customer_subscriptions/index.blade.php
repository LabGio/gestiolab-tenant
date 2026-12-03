@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $today = \Carbon\Carbon::today();
        $assistanceSettings = \App\Models\TenantAssistanceSettings::current();
        $expiringDays = (int) $assistanceSettings->expiring_days_threshold;
        $expiringUntil = $today->copy()->addDays($expiringDays);
        $lowThreshold = (int) $assistanceSettings->remaining_minutes_low_threshold;
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-people me-2"></i>Abbonamenti Clienti</h1>
        <a href="{{ route('customer-subscriptions.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuovo Abbonamento Cliente
        </a>
    </div>

    <form class="row g-2 align-items-end mb-3" method="GET" action="{{ route('customer-subscriptions.index') }}">
        <div class="col-md-6">
            @php
                $selectedCustomerName = '';
                if (!empty($customerId)) {
                    $selectedCustomerName = $customers->firstWhere('id', (int) $customerId)?->company_name ?? '';
                }
            @endphp
            <label for="customer_search">Cliente</label>
            <input
                type="text"
                class="form-control"
                id="customer_search"
                name="customer_search"
                list="customers_datalist"
                value="{{ $selectedCustomerName }}"
                placeholder="-- Seleziona un cliente --"
                autocomplete="off"
            >
            <input type="hidden" id="customer_id" name="customer_id" value="{{ $customerId }}">
            <datalist id="customers_datalist">
                @foreach($customers as $customer)
                    <option value="{{ $customer->company_name }}" data-id="{{ $customer->id }}"></option>
                @endforeach
            </datalist>
        </div>
        <div class="col-md-3 d-flex align-items-center" style="gap: .5rem;">
            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select id="per_page" name="per_page" onchange="this.form.submit()" class="form-select" style="width: auto;">
                <option value="5" {{ request('per_page') == 5 ? 'selected' : '' }}>5</option>
                <option value="10" {{ request('per_page') == 10 || !request('per_page') ? 'selected' : '' }}>10</option>
                <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
            </select>
        </div>
        <div class="col-md-3 d-flex" style="gap: .5rem;">
            <button class="btn btn-outline-primary" type="submit"><i class="bi bi-search"></i> Cerca</button>
            <a class="btn btn-outline-secondary" href="{{ route('customer-subscriptions.index') }}"><i class="bi bi-x-circle"></i> Reset</a>
        </div>
    </form>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const customerInput = document.getElementById('customer_search');
            const customerIdInput = document.getElementById('customer_id');
            const datalist = document.getElementById('customers_datalist');

            if (!customerInput || !customerIdInput || !datalist) return;

            const syncCustomerId = function () {
                const value = (customerInput.value || '').trim();
                const option = Array.from(datalist.options).find(o => (o.value || '').trim() === value);
                customerIdInput.value = option ? (option.dataset.id || '') : '';
            };

            customerInput.addEventListener('input', syncCustomerId);
            customerInput.addEventListener('change', syncCustomerId);
            if (customerInput.form) {
                customerInput.form.addEventListener('submit', syncCustomerId);
            }
        });
    </script>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Cliente</th>
                <th>Piano</th>
                <th>Tipo</th>
                <th>Periodo</th>
                <th class="text-end">Ore</th>
                <th class="text-end">Residuo (ore)</th>
                <th class="text-end">Differiti (min)</th>
                <th>Stato</th>
                <th class="text-end">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($customerSubscriptions as $cs)
                @php
                    $remainingHours = $cs->remaining_minutes !== null
                        ? rtrim(rtrim(number_format($cs->remaining_minutes / 60, 2, ',', '.'), '0'), ',')
                        : null;
                @endphp
                <tr>
                    <td>{{ $cs->id }}</td>
                    <td>{{ $cs->customer?->company_name }}</td>
                    <td>{{ $cs->subscription?->name }}</td>
                    <td><span class="badge bg-info text-dark">{{ $cs->subscription?->type_label ?? 'A scalare' }}</span></td>
                    <td>{{ $cs->start_date?->format('d/m/Y') }} - {{ $cs->end_date?->format('d/m/Y') }}</td>
                    <td class="text-end">{{ $cs->tracksHours() ? $cs->monthly_hours : '—' }}</td>
                    <td class="text-end">{{ $cs->tracksHours() ? ($remainingHours . ' h') : '—' }}</td>
                    <td class="text-end">{{ $cs->tracksHours() ? ($cs->deferred_minutes ?? 0) : '—' }}</td>
                    @php
                        $statusLabel = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'expired' => 'Scaduto'][$cs->status] ?? $cs->status;

                        $remaining = (int) ($cs->remaining_minutes ?? 0);
                        $isExpiredByDate = $cs->end_date ? $cs->end_date->lt($today) : false;
                        $tracksHours = $cs->tracksHours();
                        $isDepleted = $tracksHours && $remaining <= 0;
                        $isLow = $tracksHours && !$isDepleted && $lowThreshold > 0 && $remaining <= $lowThreshold;
                        $isExpiring = !$isExpiredByDate && $cs->end_date ? $cs->end_date->between($today, $expiringUntil, true) : false;
                    @endphp
                    <td>
                        <span class="badge bg-{{ $cs->status === 'active' ? 'success' : ($cs->status === 'suspended' ? 'warning' : 'secondary') }}">{{ $statusLabel }}</span>
                        @if($cs->status === 'active')
                            @if($isDepleted)
                                <span class="badge bg-danger ms-1">Ore finite</span>
                            @elseif($isLow)
                                <span class="badge bg-warning text-dark ms-1">Minuti bassi</span>
                            @endif
                            @if($isExpiring)
                                <span class="badge bg-info text-dark ms-1">In scadenza</span>
                            @endif
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-three-dots-vertical"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end action-menu">
                                <li>
                                    <a class="dropdown-item action-item action-view" href="{{ route('customer-subscriptions.show', $cs) }}">
                                        <i class="bi bi-eye"></i> Visualizza
                                    </a>
                                </li>
                                <li>
                                    <form method="POST" action="{{ route('customer-subscriptions.invoice.store', $cs) }}">
                                        @csrf
                                        <button class="dropdown-item" type="submit">
                                            <i class="bi bi-receipt"></i> Fattura quota abbonamento
                                        </button>
                                    </form>
                                </li>
                                <li>
                                    <a class="dropdown-item action-item action-edit" href="{{ route('customer-subscriptions.edit', $cs) }}">
                                        <i class="bi bi-pencil"></i> Modifica
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="{{ route('customer-subscriptions.destroy', $cs) }}" method="POST" onsubmit="return confirm('Eliminare questo abbonamento cliente?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="dropdown-item action-item action-delete">
                                            <i class="bi bi-trash"></i> Elimina
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">
        {{ $customerSubscriptions->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
