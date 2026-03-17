@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-clock-history me-2"></i>Abbonamenti</h1>
        <a href="{{ route('subscriptions.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuovo Abbonamento
        </a>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome</th>
                <th>Tipo</th>
                <th class="text-end">Ore</th>
                <th class="text-end">€/h</th>
                <th class="text-end">Totale</th>
                <th class="text-end">Durata (mesi)</th>
                <th>Attivo</th>
                <th class="text-end">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($subscriptions as $subscription)
                <tr>
                    <td>{{ $subscription->id }}</td>
                    <td>{{ $subscription->name }}</td>
                    <td><span class="badge bg-info text-dark">{{ $subscription->type_label }}</span></td>
                    <td class="text-end">{{ $subscription->isHourly() ? $subscription->monthly_hours : '—' }}</td>
                    <td class="text-end">{{ $subscription->isHourly() ? number_format((float) ($subscription->hourly_rate ?? 0), 2, ',', '.') : '—' }}</td>
                    <td class="text-end">{{ number_format((float) $subscription->price, 2, ',', '.') }}</td>
                    <td class="text-end">{{ $subscription->duration_months }}</td>
                    <td>
                        @if($subscription->is_active)
                            <span class="badge bg-success">Sì</span>
                        @else
                            <span class="badge bg-secondary">No</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-three-dots-vertical"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end action-menu">
                                <li>
                                    <a class="dropdown-item action-item action-view" href="{{ route('subscriptions.show', $subscription) }}">
                                        <i class="bi bi-eye"></i> Visualizza
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item action-item action-edit" href="{{ route('subscriptions.edit', $subscription) }}">
                                        <i class="bi bi-pencil"></i> Modifica
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="{{ route('subscriptions.destroy', $subscription) }}" method="POST" onsubmit="return confirm('Eliminare questo abbonamento?')">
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

    <div class="d-flex justify-content-center mt-3">
        {{ $subscriptions->links('pagination::bootstrap-5') }}
    </div>
</div>
@endsection
