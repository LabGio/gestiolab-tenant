@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Report Movimenti Conto Terzi</h1>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3">
            <label class="form-label">Dal</label>
            <input type="date" name="from_date" class="form-control" value="{{ $from }}">
        </div>
        <div class="col-md-3">
            <label class="form-label">Al</label>
            <input type="date" name="to_date" class="form-control" value="{{ $to }}">
        </div>
        <div class="col-md-6 d-flex align-items-end gap-2">
            <button class="btn btn-outline-primary">Applica</button>
            <a href="{{ route('third-party.reports.movements') }}" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>

    <div class="card mb-3">
        <div class="card-header">Riepilogo per committente</div>
        <div class="card-body">
            <table class="table table-sm mb-0">
                <thead><tr><th>Committente</th><th>Movimenti</th><th>Valore</th></tr></thead>
                <tbody>
                    @forelse($summaryByPrincipal as $principal => $summary)
                        <tr>
                            <td>{{ $principal }}</td>
                            <td>{{ $summary['rows'] }}</td>
                            <td>€ {{ number_format($summary['total_value'], 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">Nessun movimento nel periodo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <table class="table table-striped">
        <thead>
            <tr>
                <th>Data</th>
                <th>DDT</th>
                <th>Committente</th>
                <th>Articolo</th>
                <th>Qtà</th>
                <th>Prezzo</th>
                <th>Subtotale</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($row->ddt_date)->format('d/m/Y') }}</td>
                    <td><a href="{{ route('ddts.show', $row->ddt_id) }}">{{ $row->ddt_number ?: ('#'.$row->ddt_id) }}</a></td>
                    <td>{{ $row->principal_name }}</td>
                    <td>{{ $row->product_name }}</td>
                    <td>{{ number_format((float) $row->quantity, 3, ',', '.') }}</td>
                    <td>€ {{ number_format((float) $row->price, 2, ',', '.') }}</td>
                    <td>€ {{ number_format((float) $row->subtotal, 2, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted">Nessun movimento.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
