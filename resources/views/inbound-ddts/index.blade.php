@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>DDT Carico Conto Terzi</h1>
        <a href="{{ route('inbound-ddts.create') }}" class="btn btn-primary">Nuovo DDT Carico</a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
            <select name="principal_customer_id" class="form-control">
                <option value="">Tutti i committenti</option>
                @foreach($principals as $principal)
                    <option value="{{ $principal->id }}" {{ (string) request('principal_customer_id') === (string) $principal->id ? 'selected' : '' }}>{{ $principal->company_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="status" class="form-control">
                <option value="">Tutti gli stati</option>
                <option value="open" {{ request('status') === 'open' ? 'selected' : '' }}>Aperto</option>
                <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completato</option>
            </select>
        </div>
        <div class="col-md-5 d-flex gap-2">
            <button class="btn btn-outline-primary">Cerca</button>
            <a href="{{ route('inbound-ddts.index') }}" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped align-middle mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Numero DDT committente</th>
                <th>Data DDT committente</th>
                <th>Committente</th>
                <th>Stato</th>
                <th>Righe</th>
                <th class="text-end">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @forelse($inboundDdts as $ddt)
                <tr>
                    <td>{{ $ddt->id }}</td>
                    <td>{{ $ddt->document_number }}</td>
                    <td>{{ optional($ddt->document_date)->format('d/m/Y') }}</td>
                    <td>{{ $ddt->principalCustomer?->company_name }}</td>
                    <td>{{ $ddt->status === 'completed' ? 'Completato' : 'Aperto' }}</td>
                    <td>{{ $ddt->items->count() }}</td>
                    <td class="text-end">
                        <a href="{{ route('inbound-ddts.show', $ddt) }}" class="btn btn-sm btn-outline-primary">Dettagli</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted">Nessun DDT carico presente.</td></tr>
            @endforelse
        </tbody>
    </table>
        </div>
    </div>

    {{ $inboundDdts->links('pagination::bootstrap-5') }}
</div>
@endsection
