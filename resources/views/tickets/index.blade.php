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
        <h1><i class="bi bi-ticket-perforated me-2"></i>Ticket</h1>
        <a href="{{ route('tickets.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuovo Ticket
        </a>
    </div>

    <form class="row g-2 align-items-end mb-3" method="GET" action="{{ route('tickets.index') }}">
        <div class="col-md-5">
            <label class="form-label">Cliente</label>
            <select name="customer_id" class="form-select">
                <option value="">Tutti</option>
                @foreach($customers as $c)
                    <option value="{{ $c->id }}" {{ (string)$customerId === (string)$c->id ? 'selected' : '' }}>{{ $c->company_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Stato</label>
            <select name="status" class="form-select">
                <option value="">Tutti</option>
                @foreach(['open','in_progress','closed'] as $st)
                    <option value="{{ $st }}" {{ (string)$status === (string)$st ? 'selected' : '' }}>{{ $ticketStatusLabels[$st] ?? $st }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Per pagina</label>
            <select name="per_page" class="form-select">
                @foreach([5,10,25,50] as $n)
                    <option value="{{ $n }}" {{ (string)request('per_page', 10) === (string)$n ? 'selected' : '' }}>{{ $n }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex" style="gap: .5rem;">
            <button class="btn btn-outline-primary" type="submit"><i class="bi bi-search"></i> Cerca</button>
            <a class="btn btn-outline-secondary" href="{{ route('tickets.index') }}">Reset</a>
        </div>
    </form>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Cliente</th>
                <th>Richiesta</th>
                <th>Stato</th>
                <th>Fattura</th>
                <th class="text-end">Lavorati (min)</th>
                <th class="text-end">Extra (min)</th>
                <th class="text-end">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($tickets as $t)
                <tr>
                    <td>{{ $t->id }}</td>
                    <td>{{ $t->customer?->company_name }}</td>
                    <td>
                        <div>{{ $t->title }}</div>
                        <div class="mt-1">
                            @if($t->customer_subscription_id)
                                <span class="badge bg-primary">In abbonamento</span>
                                @if($t->subscription?->subscription?->name)
                                    <span class="badge bg-light text-dark">{{ $t->subscription->subscription->name }}</span>
                                @endif
                            @else
                                <span class="badge bg-dark">A consumo</span>
                            @endif

                            @if((int)($t->extra_minutes ?? 0) > 0)
                                <span class="badge bg-danger">Extra</span>
                            @endif
                            @if((int)($t->deferred_minutes_total ?? 0) > 0)
                                <span class="badge bg-warning text-dark">Differiti</span>
                            @endif
                            @if($t->workOrder)
                                <span class="badge bg-info text-dark">WorkOrder</span>
                            @endif
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-{{ $t->status === 'closed' ? 'secondary' : ($t->status === 'in_progress' ? 'warning' : 'success') }}">{{ $ticketStatusLabels[$t->status] ?? $t->status }}</span>
                    </td>
                    <td>
                        @if($t->invoice)
                            <a class="badge bg-success text-decoration-none" href="{{ route('invoices.show', $t->invoice) }}">
                                {{ $t->invoice->invoice_number ?: ('#' . $t->invoice->id) }}
                            </a>
                        @else
                            <span class="badge bg-light text-dark">—</span>
                        @endif
                    </td>
                    <td class="text-end">{{ $t->worked_minutes }}</td>
                    <td class="text-end">{{ $t->extra_minutes }}</td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-three-dots-vertical"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end action-menu">
                                <li>
                                    <a class="dropdown-item action-item action-view" href="{{ route('tickets.show', $t) }}">
                                        <i class="bi bi-eye"></i> Apri
                                    </a>
                                </li>
                                @if($t->invoice)
                                    <li>
                                        <a class="dropdown-item" href="{{ route('invoices.show', $t->invoice) }}">
                                            <i class="bi bi-receipt"></i> Apri fattura
                                        </a>
                                    </li>
                                @elseif($t->status === 'closed')
                                    <li>
                                        <form method="POST" action="{{ route('tickets.invoice.store', $t) }}">
                                            @csrf
                                            <button class="dropdown-item" type="submit">
                                                <i class="bi bi-receipt"></i> Crea fattura
                                            </button>
                                        </form>
                                    </li>
                                @endif
                                <li>
                                    <a class="dropdown-item action-item action-edit" href="{{ route('tickets.edit', $t) }}">
                                        <i class="bi bi-pencil"></i> Modifica
                                    </a>
                                </li>
                                @if(app(\App\Services\TenantFeatures::class)->enabled('workorder'))
                                    <li>
                                        <a class="dropdown-item" href="{{ route('tickets.work-order.edit', $t) }}">
                                            <i class="bi bi-tools"></i> Gestisci WorkOrder
                                        </a>
                                    </li>
                                @endif
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="{{ route('tickets.destroy', $t) }}" method="POST" onsubmit="return confirm('Eliminare questo ticket?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="dropdown-item action-item action-delete" type="submit">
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
        {{ $tickets->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
