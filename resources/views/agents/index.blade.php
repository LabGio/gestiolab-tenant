@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Agenti di vendita</h1>
        <a href="{{ route('agents.create') }}" class="btn btn-primary">Nuovo agente</a>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Email</th>
                            <th>Telefono</th>
                            <th>Attivo</th>
                            <th>Pratiche</th>
                            <th>Ultimo login</th>
                            <th class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($agents as $agent)
                            <tr>
                                <td>{{ $agent->name }}</td>
                                <td>{{ $agent->email }}</td>
                                <td>{{ $agent->phone ?: '-' }}</td>
                                <td>{!! $agent->is_active ? '<span class="badge bg-success">Si</span>' : '<span class="badge bg-secondary">No</span>' !!}</td>
                                <td>{{ $agent->sales_cases_count }}</td>
                                <td>{{ $agent->last_login_at ? $agent->last_login_at->format('d/m/Y H:i') : '-' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('agents.edit', $agent) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                                    <form method="POST" action="{{ route('agents.destroy', $agent) }}" class="d-inline" onsubmit="return confirm('Eliminare questo agente?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $agents->links() }}
        </div>
    </div>
</div>
@endsection
