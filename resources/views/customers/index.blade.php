@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-people me-2"></i>Anagrafiche</h1>
        <a href="{{ route('customers.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Aggiungi Anagrafica
        </a>
    </div>
    @if($trashed)
        <a href="{{ route('customers.index') }}" class="btn btn-secondary mb-3">
            <i class="bi bi-eye"></i> Visualizza Attivi
        </a>
    @else
        <a href="{{ route('customers.index', ['trashed' => 1]) }}" class="btn btn-secondary mb-3">
            <i class="bi bi-trash"></i> Visualizza Eliminati
        </a>
    @endif
    <div class="mb-3">
        <form method="GET" action="{{ route('customers.index') }}" class="d-flex align-items-center" style="gap: .5rem;">
            <input type="hidden" name="trashed" value="{{ $trashed ? 1 : 0 }}">
            <input type="search" name="search" placeholder="Cerca..." value="{{ request('search') }}" class="form-control" style="max-width: 300px;">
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
            <a href="{{ route('customers.index', ['trashed' => $trashed ? 1 : 0]) }}" class="btn btn-outline-secondary">
                <i class="bi bi-x-circle"></i> Reset
            </a>
        </form>
    </div>
    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped mb-0" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 50px;">
                    <a href="{{ route('customers.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                    @if(request('sort') == 'id')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('customers.index', array_merge(request()->query(), ['sort' => 'customer_code','direction' => (request('sort')=='customer_code' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Codice</a>
                    @if(request('sort') == 'customer_code')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 200px;">
                    <a href="{{ route('customers.index', array_merge(request()->query(), ['sort' => 'company_name','direction' => (request('sort')=='company_name' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Ragione Sociale</a>
                    @if(request('sort') == 'company_name')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 150px;">
                    <a href="{{ route('customers.index', array_merge(request()->query(), ['sort' => 'vat_number','direction' => (request('sort')=='vat_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Partita IVA</a>
                    @if(request('sort') == 'vat_number')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 200px;">
                    <a href="{{ route('customers.index', array_merge(request()->query(), ['sort' => 'email','direction' => (request('sort')=='email' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Email</a>
                    @if(request('sort') == 'email')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('customers.index', array_merge(request()->query(), ['sort' => 'phone','direction' => (request('sort')=='phone' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Telefono</a>
                    @if(request('sort') == 'phone')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">Tipo</th>
                <th style="width: 200px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @php
                $customerTypeLabels = [
                    'COMPANY' => 'Azienda',
                    'FREELANCE' => 'Libero Professionista',
                    'PRIVATE' => 'Privato',
                ];
            @endphp
            @foreach($customers as $customer)
            <tr>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $customer->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $customer->customer_code }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $customer->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $customer->vat_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $customer->email }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $customer->phone }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $customer->customer_type ? ($customerTypeLabels[$customer->customer_type] ?? $customer->customer_type) : '' }}</td>
                <td style="text-align: right;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end action-menu">
                            @if($trashed)
                                <li>
                                    <form action="{{ route('customers.restore', $customer) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="dropdown-item action-item action-restore">
                                            <i class="bi bi-arrow-counterclockwise"></i> Ripristina
                                        </button>
                                    </form>
                                </li>
                            @else
                                <li>
                                    <a class="dropdown-item action-item action-view" href="{{ route('customers.show', $customer) }}">
                                        <i class="bi bi-eye"></i> Visualizza
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item action-item action-edit" href="{{ route('customers.edit', $customer) }}">
                                        <i class="bi bi-pencil"></i> Modifica
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="{{ route('customers.destroy', $customer) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questa anagrafica?')">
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
    <div class="d-flex justify-content-center mt-3">{{ $customers->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
