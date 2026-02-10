@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Team</h1>
        <a href="{{ route('work-teams.create') }}" class="btn btn-primary">Nuovo team</a>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Attivo</th>
                            <th class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($teams as $t)
                            <tr>
                                <td>{{ $t->name }}</td>
                                <td>
                                    @if($t->is_active)
                                        <span class="badge bg-success">Sì</span>
                                    @else
                                        <span class="badge bg-secondary">No</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('work-teams.edit', $t) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                                    <form method="POST" action="{{ route('work-teams.destroy', $t) }}" class="d-inline" onsubmit="return confirm('Eliminare questo team?')">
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

            {{ $teams->links() }}
        </div>
    </div>
</div>
@endsection
