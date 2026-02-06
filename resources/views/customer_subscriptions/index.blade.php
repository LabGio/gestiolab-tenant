@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $today = \Carbon\Carbon::today();
        $expiringDays = (int) config('assistance.expiring_days_threshold', 14);
        $expiringUntil = $today->copy()->addDays($expiringDays);
        $lowThreshold = (int) config('assistance.remaining_minutes_low_threshold', 60);
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-people me-2"></i>Abbonamenti Clienti</h1>
        <a href="{{ route('customer-subscriptions.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuovo Abbonamento Cliente
        </a>
    </div>

    <form class="row g-2 align-items-end mb-3" method="GET" action="{{ route('customer-subscriptions.index') }}">
        <div class="col-md-6">
            <label class="form-label">Cliente</label>
            <select name="customer_id" class="form-select">
                <option value="">Tutti</option>
                @foreach($customers as $c)
                    <option value="{{ $c->id }}" {{ (string)$customerId === (string)$c->id ? 'selected' : '' }}>{{ $c->company_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Per pagina</label>
            <select name="per_page" class="form-select">
                @foreach([5,10,25,50] as $n)
                    <option value="{{ $n }}" {{ (string)request('per_page', 10) === (string)$n ? 'selected' : '' }}>{{ $n }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 d-flex" style="gap: .5rem;">
            <button class="btn btn-outline-primary" type="submit"><i class="bi bi-search"></i> Filtra</button>
            <a class="btn btn-outline-secondary" href="{{ route('customer-subscriptions.index') }}">Reset</a>
        </div>
    </form>

    <table class="table table-striped">
        <thead>
            <tr>
                <th>ID</th>
                <th>Cliente</th>
                <th>Piano</th>
                <th>Periodo</th>
                <th class="text-end">Ore</th>
                <th class="text-end">Residuo (min)</th>
                <th class="text-end">Differiti (min)</th>
                <th>Stato</th>
                <th class="text-end">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($customerSubscriptions as $cs)
                <tr>
                    <td>{{ $cs->id }}</td>
                    <td>{{ $cs->customer?->company_name }}</td>
                    <td>{{ $cs->subscription?->name }}</td>
                    <td>{{ $cs->start_date?->format('d/m/Y') }} - {{ $cs->end_date?->format('d/m/Y') }}</td>
                    <td class="text-end">{{ $cs->monthly_hours }}</td>
                    <td class="text-end">{{ $cs->remaining_minutes }}</td>
                    <td class="text-end">{{ $cs->deferred_minutes ?? 0 }}</td>
                    @php
                        $statusLabel = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'expired' => 'Scaduto'][$cs->status] ?? $cs->status;

                        $remaining = (int) ($cs->remaining_minutes ?? 0);
                        $isExpiredByDate = $cs->end_date ? $cs->end_date->lt($today) : false;
                        $isDepleted = $remaining <= 0;
                        $isLow = !$isDepleted && $lowThreshold > 0 && $remaining <= $lowThreshold;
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

    <div class="d-flex justify-content-center mt-3">
        {{ $customerSubscriptions->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
