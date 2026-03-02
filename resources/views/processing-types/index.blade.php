@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Lavorazioni Conto Terzi</h1>
        <a href="{{ route('processing-types.create') }}" class="btn btn-primary">Nuova Lavorazione</a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
            <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Cerca per nome/codice">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-control">
                <option value="">Tutti gli stati</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Attive</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Non attive</option>
            </select>
        </div>
        <div class="col-md-5 d-flex gap-2">
            <button class="btn btn-outline-primary">Cerca</button>
            <a href="{{ route('processing-types.index') }}" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped align-middle mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome</th>
                <th>Codice</th>
                <th>Stato</th>
                <th class="text-end">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @forelse($processingTypes as $type)
                <tr>
                    <td>{{ $type->id }}</td>
                    <td>{{ $type->name }}</td>
                    <td>{{ $type->code ?: '-' }}</td>
                    <td>{{ $type->is_active ? 'Attiva' : 'Non attiva' }}</td>
                    <td class="text-end">
                        <a href="{{ route('processing-types.edit', $type) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                        <form action="{{ route('processing-types.destroy', $type) }}" method="POST" class="d-inline" onsubmit="return confirm('Eliminare lavorazione?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Elimina</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted">Nessuna lavorazione configurata.</td></tr>
            @endforelse
        </tbody>
    </table>
        </div>
    </div>

    {{ $processingTypes->links('pagination::bootstrap-5') }}
</div>
@endsection
