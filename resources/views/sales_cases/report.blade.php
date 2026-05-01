@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Report pratiche agenti</h1>
        <a href="{{ route('sales-cases.index') }}" class="btn btn-outline-secondary">Torna alle pratiche</a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('sales-cases.report') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Dal</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $fromDate }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Al</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $toDate }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Agente</label>
                    <select name="agent_id" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($agents as $agent)
                            <option value="{{ $agent->id }}" @selected((string) ($filters['agent_id'] ?? '') === (string) $agent->id)>{{ $agent->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100">Aggiorna</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach($byStatus as $row)
            <div class="col-md-4 col-xl-2">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ $row['label'] }}</div>
                        <div class="fs-4 fw-semibold">{{ $row['count'] }}</div>
                        <div class="small text-muted">Valore {{ number_format($row['value'], 2, ',', '.') }} EUR</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header">Per agente</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Agente</th>
                                    <th>Totali</th>
                                    <th>Vendute</th>
                                    <th>Perse</th>
                                    <th>Aperte</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($byAgent as $row)
                                    <tr>
                                        <td>{{ $row['agent_name'] }}</td>
                                        <td>{{ $row['total'] }}</td>
                                        <td>{{ $row['won'] }}</td>
                                        <td>{{ $row['lost'] }}</td>
                                        <td>{{ $row['open'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header">Dettaglio pratiche</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Cliente</th>
                                    <th>Agente</th>
                                    <th>Stato</th>
                                    <th>Esito</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($salesCases as $salesCase)
                                    <tr>
                                        <td>#{{ $salesCase->id }}</td>
                                        <td>{{ $salesCase->customer?->company_name }}</td>
                                        <td>{{ $salesCase->agent?->name ?? 'Non assegnato' }}</td>
                                        <td>{{ $salesCase->status_label }}</td>
                                        <td>{{ $salesCase->result_reason ?: '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
