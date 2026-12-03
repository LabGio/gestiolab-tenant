@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-file-earmark-text me-2"></i>Preventivi</h1>
        <a href="{{ route('quotes.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuovo Preventivo
        </a>
    </div>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'confirmed' => 'Confermato',
            'sent' => 'Inviato',
            'accepted' => 'Accettato',
            'rejected' => 'Rifiutato',
            'converted' => 'Convertito',
        ];

        $status_color = [
            'draft' => 'text-warning',
            'confirmed' => 'text-primary',
            'sent' => 'text-primary',
            'accepted' => 'text-success',
            'rejected' => 'text-danger',
            'converted' => 'text-secondary',
        ];
    @endphp
    <div class="mb-3">
        <form method="GET" action="{{ route('quotes.index') }}" class="d-flex align-items-center" style="gap: .5rem;">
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
            <a href="{{ route('quotes.index') }}" class="btn btn-outline-secondary">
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
                    <a href="{{ route('quotes.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                </th>
                <th style="width: 140px;">
                    <a href="{{ route('quotes.index', array_merge(request()->query(), ['sort' => 'quote_number','direction' => (request('sort')=='quote_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Numero</a>
                </th>
                <th style="width: 150px;">
                    <a href="{{ route('quotes.index', array_merge(request()->query(), ['sort' => 'customer','direction' => (request('sort')=='customer' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Cliente</a>
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('quotes.index', array_merge(request()->query(), ['sort' => 'quote_date','direction' => (request('sort')=='quote_date' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Data</a>
                </th>
                <th style="width: 100px;">Totale</th>
                <th style="width: 100px;">Stato</th>
                <th style="width: 250px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($quotes as $quote)
            <tr>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $quote->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $quote->quote_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($quote->customer)->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $quote->quote_date ? $quote->quote_date->format('d/m/Y') : '' }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <span class="quote-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($quote->total, 2, ',', '.') }}</span>
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <i class="bi bi-circle-fill me-1 {{ $status_color[$quote->status] ?? 'text-secondary' }}" style="font-size: .55rem; vertical-align: middle;"></i>
                    {{ $status_it[$quote->status] ?? $quote->status }}
                </td>
                <td style="text-align: right;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end action-menu">
                            <li>
                                <a class="dropdown-item action-item action-view" href="{{ route('quotes.show', $quote) }}">
                                    <i class="bi bi-eye"></i> Visualizza
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-edit" href="{{ route('quotes.edit', $quote) }}">
                                    <i class="bi bi-pencil"></i> Modifica
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-pdf" href="{{ route('quotes.pdf', $quote) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-file-pdf"></i> Scarica PDF
                                </a>
                            </li>
                            <li>
                                <form action="{{ route('quotes.send_pdf_email', $quote) }}" method="POST" onsubmit="return confirm('Inviare il PDF del preventivo al cliente via email?')">
                                    @csrf
                                    <button type="submit" class="dropdown-item action-item action-email">
                                        <i class="bi bi-envelope"></i> Invia PDF via email
                                    </button>
                                </form>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('quotes.destroy', $quote) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questo preventivo?')">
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
    <div class="d-flex justify-content-center mt-3">{{ $quotes->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>

@endsection
