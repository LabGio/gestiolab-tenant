@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Pratiche agenti</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('sales-cases.report') }}" class="btn btn-outline-secondary">Report esiti</a>
            <a href="{{ route('sales-cases.create') }}" class="btn btn-primary">Nuova pratica</a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('sales-cases.index') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="customer_id" class="form-label">Cliente</label>
                    <select name="customer_id" id="customer_id" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}" @selected((string) ($filters['customer_id'] ?? '') === (string) $customer->id)>{{ $customer->company_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Agente</label>
                    <select name="agent_id" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($agents as $agent)
                            <option value="{{ $agent->id }}" @selected((string) ($filters['agent_id'] ?? '') === (string) $agent->id)>{{ $agent->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Stato</label>
                    <select name="status" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($statusLabels as $status => $label)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100">Filtra</button>
                    <a href="{{ route('sales-cases.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Cliente</th>
                            <th>Agente</th>
                            <th>Titolo</th>
                            <th>Stato</th>
                            <th>Preventivo</th>
                            <th>Ordine</th>
                            <th>Valore</th>
                            <th>Aggiornata</th>
                            <th class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($salesCases as $salesCase)
                            <tr>
                                <td>#{{ $salesCase->id }}</td>
                                <td>{{ $salesCase->customer?->company_name }}</td>
                                <td>{{ $salesCase->agent?->name ?? 'Non assegnato' }}</td>
                                <td>{{ $salesCase->title }}</td>
                                <td><span class="badge text-bg-light">{{ $salesCase->status_label }}</span></td>
                                <td>
                                    @if($salesCase->quote)
                                        {{ $salesCase->quote->quote_number }} (v{{ $salesCase->quote->version_number ?? 1 }})
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $salesCase->quote?->order?->order_number ?? '—' }}</td>
                                <td>{{ $salesCase->expected_value ? number_format((float) $salesCase->expected_value, 2, ',', '.') . ' EUR' : '-' }}</td>
                                <td>{{ $salesCase->updated_at?->format('d/m/Y H:i') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('sales-cases.edit', $salesCase) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-4">Nessuna pratica trovata.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $salesCases->links() }}
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const customerSelect = document.getElementById('customer_id');

            if (!customerSelect || typeof TomSelect === 'undefined' || customerSelect.tomselect) {
                return;
            }

            new TomSelect(customerSelect, {
                create: false,
                allowEmptyOption: true,
                maxOptions: 1000,
                placeholder: 'Tutti'
            });
        });
    </script>
@endpush
