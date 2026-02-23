@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Verifica Disponibilità Conto Terzi</h1>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
            <select name="principal_customer_id" class="form-control">
                <option value="">Tutti i committenti</option>
                @foreach($principals as $principal)
                    <option value="{{ $principal->id }}" {{ (string) request('principal_customer_id') === (string) $principal->id ? 'selected' : '' }}>{{ $principal->company_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-8 d-flex gap-2">
            <button class="btn btn-outline-primary">Filtra</button>
            <a href="{{ route('third-party.reports.availability') }}" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>

    @foreach($inboundDdts as $inbound)
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <strong>{{ $inbound->document_number }}</strong>
                <span>{{ optional($inbound->document_date)->format('d/m/Y') }} · {{ $inbound->principalCustomer?->company_name }}</span>
            </div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Articolo</th>
                            <th>Caricato</th>
                            <th>Scaricato</th>
                            <th>Residuo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(($availabilityByInboundId[$inbound->id] ?? collect()) as $row)
                            <tr>
                                <td>{{ $row['product_name'] }}</td>
                                <td>{{ number_format($row['loaded_quantity'], 2, ',', '.') }}</td>
                                <td>{{ number_format($row['unloaded_quantity'], 2, ',', '.') }}</td>
                                <td>{{ number_format($row['available_quantity'], 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    {{ $inboundDdts->links('pagination::bootstrap-5') }}
</div>
@endsection
