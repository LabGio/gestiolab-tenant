@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-receipt-cutoff me-2"></i>Note di Credito</h1>
        <a href="{{ route('credit-notes.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuova Nota di Credito
        </a>
    </div>

    @php
        $status_it = [
            'draft' => 'Bozza',
            'issued' => 'Emessa',
        ];

        $status_color = [
            'draft' => 'text-warning',
            'issued' => 'text-success',
        ];
    @endphp

    <div class="mb-3">
        <form method="GET" action="{{ route('credit-notes.index') }}" class="d-flex align-items-center" style="gap: .5rem;">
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
            <a href="{{ route('credit-notes.index') }}" class="btn btn-outline-secondary">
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
                    <a href="{{ route('credit-notes.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                </th>
                <th style="width: 160px;">
                    <a href="{{ route('credit-notes.index', array_merge(request()->query(), ['sort' => 'credit_note_number','direction' => (request('sort')=='credit_note_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Numero</a>
                </th>
                <th style="width: 180px;">
                    <a href="{{ route('credit-notes.index', array_merge(request()->query(), ['sort' => 'customer','direction' => (request('sort')=='customer' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Cliente</a>
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('credit-notes.index', array_merge(request()->query(), ['sort' => 'credit_note_date','direction' => (request('sort')=='credit_note_date' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Data</a>
                </th>
                <th style="width: 110px;">Totale</th>
                <th style="width: 110px;">Stato</th>
                <th style="width: 250px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($creditNotes as $creditNote)
            <tr>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $creditNote->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $creditNote->credit_note_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($creditNote->customer)->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $creditNote->credit_note_date ? $creditNote->credit_note_date->format('d/m/Y') : '' }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <span style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($creditNote->total, 2, ',', '.') }}</span>
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <i class="bi bi-circle-fill me-1 {{ $status_color[$creditNote->status] ?? 'text-secondary' }}" style="font-size: .55rem; vertical-align: middle;"></i>
                    {{ $status_it[$creditNote->status] ?? $creditNote->status }}
                </td>
                <td style="text-align: right;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end action-menu">
                            <li>
                                <a class="dropdown-item action-item action-view" href="{{ route('credit-notes.show', $creditNote) }}">
                                    <i class="bi bi-eye"></i> Visualizza
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-edit" href="{{ route('credit-notes.edit', $creditNote) }}">
                                    <i class="bi bi-pencil"></i> Modifica
                                </a>
                            </li>
                            @if(!empty($creditNote->invoice_id))
                                <li>
                                    <a class="dropdown-item" href="{{ route('invoices.show', $creditNote->invoice_id) }}">
                                        <i class="bi bi-receipt"></i> Apri fattura
                                    </a>
                                </li>
                            @endif
                            <li>
                                <a class="dropdown-item action-item action-pdf" href="{{ route('credit-notes.pdf', $creditNote) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-file-pdf"></i> Scarica PDF
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('credit-notes.destroy', $creditNote) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questa nota di credito?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dropdown-item action-item action-delete">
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
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">{{ $creditNotes->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>

@endsection
