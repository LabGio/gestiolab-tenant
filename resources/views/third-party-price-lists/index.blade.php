@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Listini Conto Terzi</h1>
        <a href="{{ route('third-party-price-lists.create') }}" class="btn btn-primary">Nuovo Listino</a>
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
        <div class="col-md-4">
            <select name="product_id" class="form-control">
                <option value="">Tutti gli articoli</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" {{ (string) request('product_id') === (string) $product->id ? 'selected' : '' }}>{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <select name="processing_type_id" class="form-control">
                <option value="">Tutte le lavorazioni</option>
                @foreach($processingTypes as $processingType)
                    <option value="{{ $processingType->id }}" {{ (string) request('processing_type_id') === (string) $processingType->id ? 'selected' : '' }}>{{ $processingType->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-12 d-flex gap-2">
            <button type="submit" class="btn btn-outline-primary">Cerca</button>
            <a href="{{ route('third-party-price-lists.index') }}" class="btn btn-outline-secondary">Reset</a>
            <a href="{{ route('third-party-price-lists.export', request()->query()) }}" class="btn btn-outline-success">Export CSV</a>
        </div>
    </form>

    <form method="POST" action="{{ route('third-party-price-lists.import') }}" enctype="multipart/form-data" class="mb-3 d-flex gap-2 align-items-center">
        @csrf
        <input type="file" name="csv_file" class="form-control" style="max-width: 360px;" required>
        <button type="submit" class="btn btn-outline-dark">Import CSV</button>
    </form>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped align-middle mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Committente</th>
                <th>Articolo</th>
                <th>Lavorazione</th>
                <th>Prezzo</th>
                <th>Validità</th>
                <th class="text-end">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @forelse($priceLists as $row)
                <tr>
                    <td>{{ $row->id }}</td>
                    <td>{{ $row->principalCustomer?->company_name }}</td>
                    <td>{{ $row->product?->name }}</td>
                    <td>{{ $row->processingType?->name ?? $row->processing_type ?: '-' }}</td>
                    <td>{{ $row->currency }} {{ number_format($row->unit_price, 2, ',', '.') }}</td>
                    <td>{{ optional($row->valid_from)->format('d/m/Y') ?: '-' }} → {{ optional($row->valid_to)->format('d/m/Y') ?: '-' }}</td>
                    <td class="text-end">
                        <a href="{{ route('third-party-price-lists.edit', $row) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                        <form action="{{ route('third-party-price-lists.destroy', $row) }}" method="POST" class="d-inline" onsubmit="return confirm('Eliminare il listino?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Elimina</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted">Nessun listino presente.</td></tr>
            @endforelse
        </tbody>
    </table>
        </div>
    </div>

    {{ $priceLists->links('pagination::bootstrap-5') }}
</div>
@endsection
