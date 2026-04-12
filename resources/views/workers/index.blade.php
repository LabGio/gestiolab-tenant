@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Operai</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('workers.hours-report') }}" class="btn btn-outline-secondary">Report ore</a>
            <a href="{{ route('workers.create') }}" class="btn btn-primary">Nuovo operaio</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Email</th>
                            <th>Attivo</th>
                            <th>Ultimo login</th>
                            <th class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workers as $w)
                            <tr>
                                <td>{{ $w->name }}</td>
                                <td>{{ $w->email }}</td>
                                <td>
                                    @if($w->is_active)
                                        <span class="badge bg-success">Sì</span>
                                    @else
                                        <span class="badge bg-secondary">No</span>
                                    @endif
                                </td>
                                <td>{{ $w->last_login_at ? $w->last_login_at->format('d/m/Y H:i') : '-' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('workers.edit', $w) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                                    <form method="POST" action="{{ route('workers.destroy', $w) }}" class="d-inline" onsubmit="return confirm('Eliminare questo operaio?')">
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

            {{ $workers->links() }}
        </div>
    </div>
</div>
@endsection
