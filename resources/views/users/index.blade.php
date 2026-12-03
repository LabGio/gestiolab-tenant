@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h1><i class="bi bi-people"></i> Account</h1>
        <a href="{{ route('users.create') }}" class="btn btn-primary">Nuovo account</a>
    </div>

    <div class="d-flex gap-2 mb-3">
        @if(app(\App\Services\TenantFeatures::class)->enabled('workorder'))
            <a href="{{ route('workers.index') }}" class="btn btn-outline-secondary">Gestione operai</a>
        @endif
        @if(app(\App\Services\TenantFeatures::class)->enabled('sales_agents'))
            <a href="{{ route('agents.index') }}" class="btn btn-outline-secondary">Gestione agenti</a>
        @endif
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Email</th>
                            <th>Ruolo</th>
                            <th>Stato</th>
                            <th class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                            <tr>
                                <td>{{ $user->name }}</td>
                                <td>{{ $user->email }}</td>
                                <td>
                                    @php $role = $user->roles->pluck('name')->first(); @endphp
                                    <span class="badge text-bg-secondary">{{ $role ?? '—' }}</span>
                                </td>
                                <td>{{ $user->is_active ? 'Attivo' : 'Sospeso' }}</td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('users.edit', $user) }}">Modifica</a>

                                    <form method="POST" action="{{ route('users.destroy', $user) }}" class="d-inline" onsubmit="return confirm('Eliminare questo utente?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">Nessun utente gestionale.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3">
        {{ $users->links() }}
    </div>
</div>
@endsection
