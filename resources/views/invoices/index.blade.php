@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Fatture</h1>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'sent' => 'Inviata',
            'paid' => 'Pagata',
        ];
    @endphp
    <a href="{{ route('invoices.create') }}" class="btn btn-primary">Aggiungi Fattura</a>

    <div class="mb-3">
        <form method="GET" action="{{ route('invoices.index') }}" class="d-flex align-items-center" style="gap: .5rem; margin-top: 1rem;">
            <input type="search" name="search" placeholder="Cerca... (numero, cliente, stato)" value="{{ request('search') }}" class="form-control" style="max-width: 360px;">
            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select name="per_page" onchange="this.form.submit()" class="form-select" style="width: auto;">
                <option value="5" {{ request('per_page') == 5 ? 'selected' : '' }}>5</option>
                <option value="10" {{ request('per_page') == 10 || !request('per_page') ? 'selected' : '' }}>10</option>
                <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
            </select>
            <button type="submit" class="btn btn-outline-primary">Cerca</button>
        </form>
    </div>

        <table class="table table-striped mt-3" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 50px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                    @if(request('sort') == 'id')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 140px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'invoice_number','direction' => (request('sort')=='invoice_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Numero</a>
                    @if(request('sort') == 'invoice_number')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 150px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'customer','direction' => (request('sort')=='customer' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Cliente</a>
                    @if(request('sort') == 'customer')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'invoice_date','direction' => (request('sort')=='invoice_date' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Data</a>
                    @if(request('sort') == 'invoice_date')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 100px;">Totale</th>
                <th style="width: 100px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'status','direction' => (request('sort')=='status' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Stato</a>
                    @if(request('sort') == 'status')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 250px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoices as $invoice)
            <tr>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $invoice->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $invoice->invoice_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($invoice->customer)->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : '' }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <span class="order-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($invoice->total, 2, ',', '.') }}</span>
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $status_it[$invoice->status] ?? $invoice->status }}</td>
                <td style="text-align: right;">
                    <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-info btn-sm">Visualizza</a>
                    <a href="{{ route('invoices.edit', $invoice) }}" class="btn btn-warning btn-sm">Modifica</a>
                    <a href="{{ route('invoices.pdf', $invoice) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">PDF</a>
                    <form action="{{ route('invoices.destroy', $invoice) }}" method="POST" style="display:inline;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Sei sicuro di voler eliminare questa fattura?')">Elimina</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="d-flex justify-content-center mt-3">{{ $invoices->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>

@endsection
