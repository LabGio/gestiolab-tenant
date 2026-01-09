@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-cart-check me-2"></i>Ordini</h1>
        <a href="{{ route('orders.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Aggiungi Ordine
        </a>
    </div>
    @php
        $status_it = [
            'pending' => 'In attesa',
            'processing' => 'In lavorazione',
            'shipped' => 'Spedito',
            'delivered' => 'Consegnato',
            'new' => 'Nuovo',
        ];
    @endphp
    <div class="mb-3">
        <form method="GET" action="{{ route('orders.index') }}" class="d-flex align-items-center" style="gap: .5rem;">
            <input type="search" name="search" placeholder="Cerca... (numero, cliente, stato)" value="{{ request('search') }}" class="form-control" style="max-width: 360px;">
            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select name="per_page" onchange="this.form.submit()" class="form-select" style="width: auto;">
                <option value="5" {{ request('per_page') == 5 ? 'selected' : '' }}>5</option>
                <option value="10" {{ request('per_page') == 10 || !request('per_page') ? 'selected' : '' }}>10</option>
                <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
            </select>
            <button type="submit" class="btn btn-outline-primary">
                <i class="bi bi-search"></i> Cerca
            </button>
        </form>
    </div>

    <table class="table table-striped mt-3" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 50px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                    @if(request('sort') == 'id')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 140px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'order_number','direction' => (request('sort')=='order_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Numero Ordine</a>
                    @if(request('sort') == 'order_number')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 150px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'customer','direction' => (request('sort')=='customer' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Cliente</a>
                    @if(request('sort') == 'customer')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'order_date','direction' => (request('sort')=='order_date' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Data Ordine</a>
                    @if(request('sort') == 'order_date')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 100px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'total','direction' => (request('sort')=='total' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Totale</a>
                    @if(request('sort') == 'total')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 100px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'status','direction' => (request('sort')=='status' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Stato</a>
                    @if(request('sort') == 'status')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 250px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($orders as $order)
            <tr>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $order->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $order->order_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($order->customer)->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $order->order_date ? $order->order_date->format('d/m/Y') : '' }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <span class="order-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($order->total, 2, ',', '.') }}</span>
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $status_it[$order->status] ?? $order->status }}</td>
                <td style="text-align: right;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li>
                                <a class="dropdown-item" href="{{ route('orders.show', $order) }}">
                                    <i class="bi bi-eye"></i> Visualizza
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="{{ route('orders.edit', $order) }}">
                                    <i class="bi bi-pencil"></i> Modifica
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="{{ route('orders.pdf', $order) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-file-pdf"></i> Scarica PDF
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('orders.destroy', $order) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questo ordine?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dropdown-item text-danger">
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
    <div class="d-flex justify-content-center mt-3">{{ $orders->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
