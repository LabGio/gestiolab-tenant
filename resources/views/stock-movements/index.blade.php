@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 mb-1">Magazzino</h1>
            <div class="text-muted">Giacenze, movimenti e prodotti da riordinare.</div>
        </div>
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Catalogo prodotti</a>
    </div>

    @if($lowStockProducts->isNotEmpty())
        <div class="card border-warning shadow-sm mb-3">
            <div class="card-header bg-warning-subtle fw-semibold">
                Sottoscorta <span class="badge text-bg-warning">{{ $lowStockProducts->count() }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Prodotto</th>
                            <th>Codice</th>
                            <th class="text-end">Disponibile</th>
                            <th class="text-end">Soglia minima</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lowStockProducts as $product)
                            <tr>
                                <td><a href="{{ route('products.show', $product) }}">{{ $product->name }}</a></td>
                                <td>{{ $product->sku }}</td>
                                <td class="text-end text-danger fw-semibold">{{ number_format((float) $product->stock, 3, ',', '.') }}</td>
                                <td class="text-end">{{ number_format((float) $product->minimum_stock, 3, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="alert alert-success">Nessun prodotto sotto la soglia minima impostata.</div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold">Registra un movimento o un inventario</div>
        <div class="card-body">
            <form method="POST" action="{{ route('stock-movements.store') }}" class="row g-3 align-items-end">
                @csrf
                <div class="col-12 col-lg-5">
                    <label for="product_id" class="form-label">Prodotto</label>
                    <select id="product_id" name="product_id" class="form-select" required>
                        <option value="">Seleziona un prodotto</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" @selected((string) old('product_id', $selectedProductId) === (string) $product->id)>
                                {{ $product->name }} · {{ $product->sku }} · giacenza {{ number_format((float) $product->stock, 3, ',', '.') }}
                            </option>
                        @endforeach
                    </select>
                    @error('product_id')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-4 col-lg-2">
                    <label for="operation" class="form-label">Operazione</label>
                    <select id="operation" name="operation" class="form-select" required>
                        <option value="in" @selected(old('operation') === 'in')>Carico</option>
                        <option value="out" @selected(old('operation') === 'out')>Scarico</option>
                        <option value="count" @selected(old('operation') === 'count')>Inventario (giacenza reale)</option>
                    </select>
                    @error('operation')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-4 col-lg-2">
                    <label for="quantity" class="form-label">Quantità / conteggio</label>
                    <input id="quantity" name="quantity" type="number" class="form-control" min="0" step="0.001" value="{{ old('quantity') }}" required>
                    @error('quantity')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="notes" class="form-label">Causale / note</label>
                    <input id="notes" name="notes" type="text" class="form-control" maxlength="1000" value="{{ old('notes') }}">
                    @error('notes')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <div class="form-text mb-2">Lo scarico non può superare la giacenza. Con “Inventario” inserisci la quantità fisicamente contata; il gestionale registra la differenza.</div>
                    <button type="submit" class="btn btn-primary">Registra movimento</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Storico movimenti</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Prodotto</th>
                        <th>Causale</th>
                        <th>Riferimento</th>
                        <th class="text-end">Movimento</th>
                        <th>Operatore</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($movements as $movement)
                        <tr>
                            <td>{{ $movement->created_at?->format('d/m/Y H:i') }}</td>
                            <td>
                                @if($movement->product)
                                    <a href="{{ route('products.show', $movement->product) }}">{{ $movement->product->name }}</a>
                                    <div class="small text-muted">{{ $movement->product->sku }}</div>
                                @else
                                    Prodotto non disponibile
                                @endif
                            </td>
                            <td>{{ str_replace('_', ' ', ucfirst($movement->reason ?? 'movimento')) }}</td>
                            <td>{{ $movement->ddt?->ddt_number ?? $movement->notes ?? $movement->receivedInvoice?->invoice_number ?? '—' }}</td>
                            <td class="text-end {{ $movement->direction === 'in' ? 'text-success' : 'text-danger' }}">
                                {{ $movement->direction === 'in' ? '+' : '−' }}{{ number_format((float) $movement->quantity, 3, ',', '.') }}
                            </td>
                            <td>{{ $movement->creator?->name ?? 'Sistema' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Nessun movimento registrato.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $movements->links() }}</div>
    </div>
</div>
@endsection
