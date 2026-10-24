@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-box-seam me-2"></i>Prodotti</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('product-categories.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-tags"></i> Categorie
            </a>
            <a href="{{ route('stock-movements.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-boxes"></i> Magazzino
            </a>
            <a href="{{ route('products.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Aggiungi Prodotto
            </a>
        </div>
    </div>
    <div class="d-flex align-items-center flex-nowrap mb-3" style="gap: .5rem;">
        <form method="GET" action="{{ route('products.index') }}" class="d-flex align-items-center flex-nowrap flex-grow-1" style="gap: .5rem;">
            <input type="search" name="search" value="{{ request('search') }}" class="form-control" style="max-width: 360px;" placeholder="Cerca per nome, barcode...">
            <button class="btn btn-outline-primary" type="submit">
                <i class="bi bi-search"></i> Cerca
            </button>
            <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-x-circle"></i> Reset
            </a>
        </form>

        <form method="GET" action="{{ route('products.index') }}" class="d-flex align-items-center flex-nowrap" style="gap: .5rem;">
            <input type="hidden" name="trashed" value="{{ $trashed ? 1 : 0 }}">
            <input type="hidden" name="page" value="1">
            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select id="per_page" name="per_page" class="form-select" style="width: auto;" onchange="this.form.submit()">
                @foreach([5,10,25,50] as $size)
                    <option value="{{ $size }}" {{ (int) request('per_page', 10) === $size ? 'selected' : '' }}>{{ $size }}</option>
                @endforeach
            </select>
        </form>

        @if($trashed)
            <a href="{{ route('products.index', array_merge(request()->except(['trashed', 'page']), ['trashed' => 0, 'page' => 1])) }}" class="btn btn-outline-secondary ms-auto">
                <i class="bi bi-eye"></i> Visualizza Attivi
            </a>
        @else
            <a href="{{ route('products.index', array_merge(request()->except(['trashed', 'page']), ['trashed' => 1, 'page' => 1])) }}" class="btn btn-outline-secondary ms-auto">
                <i class="bi bi-trash"></i> Visualizza Eliminati
            </a>
        @endif
    </div>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
            <table class="table table-striped mb-0" style="table-layout: fixed;">
                <thead>
                    <tr>
                        <th style="width: 50px;">
                            <a href="{{ route('products.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                            @if(request('sort') == 'id')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 150px;">
                            <a href="{{ route('products.index', array_merge(request()->query(), ['sort' => 'name','direction' => (request('sort')=='name' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Nome</a>
                            @if(request('sort') == 'name')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 120px;">Codice interno</th>
                        <th style="width: 140px;">Barcode</th>
                        <th style="width: 200px;">Descrizione</th>
                        <th style="width: 100px;">
                            <a href="{{ route('products.index', array_merge(request()->query(), ['sort' => 'selling_price','direction' => (request('sort')=='selling_price' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Prezzo</a>
                            @if(request('sort') == 'selling_price')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 90px;">
                            <a href="{{ route('products.index', array_merge(request()->query(), ['sort' => 'vat_rate','direction' => (request('sort')=='vat_rate' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Aliquota IVA</a>
                            @if(request('sort') == 'vat_rate')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 80px;">
                            <a href="{{ route('products.index', array_merge(request()->query(), ['sort' => 'stock','direction' => (request('sort')=='stock' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Disponibilità</a>
                            @if(request('sort') == 'stock')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 100px;text-align: right;">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($products as $product)
                    <tr>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $product->id }}</td>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $product->name }}</td>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $product->sku }}</td>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $product->barcode }}</td>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $product->description }}</td>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">€{{ number_format($product->selling_price, 2) }}</td>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ number_format($product->vat_rate ?? 0, 2) }}%</td>
                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $product->stock }}</td>
                        <td style="text-align: right;">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="bi bi-three-dots-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end action-menu">
                                    @if($trashed)
                                        <li>
                                            <form action="{{ route('products.restore', $product) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="dropdown-item action-item action-restore">
                                                    <i class="bi bi-arrow-counterclockwise"></i> Ripristina
                                                </button>
                                            </form>
                                        </li>
                                    @else
                                        <li>
                                            <a class="dropdown-item action-item action-view" href="{{ route('products.show', $product) }}">
                                                <i class="bi bi-eye"></i> Visualizza
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item action-item action-edit" href="{{ route('products.edit', $product) }}">
                                                <i class="bi bi-pencil"></i> Modifica
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <form action="{{ route('products.destroy', $product) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questo prodotto?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="dropdown-item action-item action-delete">
                                                    <i class="bi bi-trash"></i> Elimina
                                                </button>
                                            </form>
                                        </li>
                                    @endif
                                </ul>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="d-flex justify-content-center mt-3">{{ $products->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
