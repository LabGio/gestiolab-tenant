@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">
            <i class="bi {{ ($role ?? 'all') === 'customer' ? 'bi-people' : (($role ?? 'all') === 'supplier' ? 'bi-truck' : 'bi-card-list') }} me-2"></i>
            {{ ($role ?? 'all') === 'customer' ? 'Clienti' : (($role ?? 'all') === 'supplier' ? 'Fornitori' : 'Anagrafiche') }}
        </h1>
        <a href="{{ route('subjects.create', request()->only(['role'])) }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuova anagrafica
        </a>
    </div>

    <div class="d-flex align-items-center flex-nowrap mb-3" style="gap: .5rem;">
        <form method="GET" action="{{ route('subjects.index') }}" class="d-flex align-items-center flex-nowrap flex-grow-1" style="gap: .5rem;">
            <input type="search" name="search" value="{{ request('search') }}" class="form-control" style="max-width: 360px;" placeholder="Cerca per nome, P.IVA, email...">
            <button class="btn btn-outline-primary" type="submit">
                <i class="bi bi-search"></i> Cerca
            </button>
            <a href="{{ route('subjects.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-x-circle"></i> Reset
            </a>
        </form>

        <form method="GET" action="{{ route('subjects.index') }}" class="d-flex align-items-center flex-nowrap" style="gap: .5rem;">
            <input type="hidden" name="trashed" value="{{ $trashed ? 1 : 0 }}">
            <input type="hidden" name="page" value="1">
            <input type="hidden" name="sort" value="{{ request('sort') }}">
            <input type="hidden" name="direction" value="{{ request('direction', 'asc') }}">
            <label for="role" class="mb-0">Ruolo:</label>
            <select id="role" name="role" class="form-select" style="width: auto;" onchange="this.form.submit()">
                <option value="all" {{ ($role ?? 'all') === 'all' ? 'selected' : '' }}>Tutti</option>
                <option value="customer" {{ ($role ?? 'all') === 'customer' ? 'selected' : '' }}>Clienti</option>
                <option value="supplier" {{ ($role ?? 'all') === 'supplier' ? 'selected' : '' }}>Fornitori</option>
            </select>
        </form>

        <form method="GET" action="{{ route('subjects.index') }}" class="d-flex align-items-center flex-nowrap" style="gap: .5rem;">
            <input type="hidden" name="trashed" value="{{ $trashed ? 1 : 0 }}">
            <input type="hidden" name="role" value="{{ $role ?? 'all' }}">
            <input type="hidden" name="page" value="1">
            <input type="hidden" name="sort" value="{{ request('sort') }}">
            <input type="hidden" name="direction" value="{{ request('direction', 'asc') }}">
            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select id="per_page" name="per_page" class="form-select" style="width: auto;" onchange="this.form.submit()">
                @foreach([5,10,25,50] as $size)
                    <option value="{{ $size }}" {{ (int) request('per_page', 10) === $size ? 'selected' : '' }}>{{ $size }}</option>
                @endforeach
            </select>
        </form>

        @if($trashed)
            <a href="{{ route('subjects.index', array_merge(request()->except(['trashed', 'page']), ['trashed' => 0, 'page' => 1])) }}" class="btn btn-outline-secondary ms-auto">
                <i class="bi bi-eye"></i> Visualizza Attivi
            </a>
        @else
            <a href="{{ route('subjects.index', array_merge(request()->except(['trashed', 'page']), ['trashed' => 1, 'page' => 1])) }}" class="btn btn-outline-secondary ms-auto">
                <i class="bi bi-trash"></i> Visualizza Eliminati
            </a>
        @endif
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-striped mb-0">
                <thead>
                    <tr>
                        <th>
                            <a href="{{ route('subjects.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                            @if(request('sort') == 'id')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th>
                            <a href="{{ route('subjects.index', array_merge(request()->query(), ['sort' => 'company_name','direction' => (request('sort')=='company_name' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Ragione Sociale</a>
                            @if(request('sort') == 'company_name')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th>
                            <a href="{{ route('subjects.index', array_merge(request()->query(), ['sort' => 'roles','direction' => (request('sort')=='roles' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Ruoli</a>
                            @if(request('sort') == 'roles')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th>P.IVA</th>
                        <th>
                            <a href="{{ route('subjects.index', array_merge(request()->query(), ['sort' => 'email','direction' => (request('sort')=='email' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Email</a>
                            @if(request('sort') == 'email')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th>Telefono</th>
                        <th class="text-end">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($subjects as $subject)
                        <tr>
                            <td>{{ $subject->id }}</td>
                            <td>{{ $subject->company_name }}</td>
                            <td>
                                @if($subject->is_customer)
                                    <span class="badge bg-primary">Cliente</span>
                                @endif
                                @if($subject->is_supplier)
                                    <span class="badge bg-warning text-dark">Fornitore</span>
                                @endif
                            </td>
                            <td>{{ $subject->vat_number ?: '-' }}</td>
                            <td>{{ $subject->email ?: '-' }}</td>
                            <td>{{ $subject->phone ?: '-' }}</td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end action-menu">
                                        @if($trashed)
                                            <li>
                                                <form action="{{ route('subjects.restore', $subject->id) }}" method="POST">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="dropdown-item action-item action-edit">
                                                        <i class="bi bi-arrow-counterclockwise"></i> Ripristina
                                                    </button>
                                                </form>
                                            </li>
                                        @else
                                            <li>
                                                <a class="dropdown-item action-item action-view" href="{{ route('subjects.show', $subject) }}">
                                                    <i class="bi bi-eye"></i> Apri
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item action-item action-edit" href="{{ route('subjects.edit', $subject) }}">
                                                    <i class="bi bi-pencil"></i> Modifica
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form action="{{ route('subjects.destroy', $subject) }}" method="POST" onsubmit="return confirm('Eliminare l\'anagrafica selezionata?')">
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
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Nessuna anagrafica trovata.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">
        {{ $subjects->appends(request()->query())->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
