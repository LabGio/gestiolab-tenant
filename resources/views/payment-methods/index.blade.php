@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="mb-0">Modalità di pagamento</h1>
            <div class="text-muted">Archivio delle condizioni di pagamento da collegare ad anagrafiche e fatture.</div>
        </div>
        <a href="{{ route('payment-methods.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle me-1"></i> Nuova modalità
        </a>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Descrizione</th>
                        <th>Tipo</th>
                        <th>Rate</th>
                        <th>Scadenza</th>
                        <th>+ Giorni</th>
                        <th>Stato</th>
                        <th>Anagrafiche</th>
                        <th>Fatture</th>
                        <th class="text-end">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($paymentMethods as $paymentMethod)
                        <tr>
                            <td class="fw-semibold">{{ $paymentMethod->name }}</td>
                            <td>{{ $paymentMethod->method_type_label }}</td>
                            <td>{{ $paymentMethod->installment_plan ?: '-' }}</td>
                            <td>{{ $paymentMethod->due_reference ?: '-' }}</td>
                            <td>{{ $paymentMethod->additional_days ? '+' . $paymentMethod->additional_days : '-' }}</td>
                            <td>
                                <span class="badge {{ $paymentMethod->is_active ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $paymentMethod->is_active ? 'Attiva' : 'Disattivata' }}
                                </span>
                            </td>
                            <td>{{ $paymentMethod->subjects_count }}</td>
                            <td>{{ $paymentMethod->invoices_count }}</td>
                            <td class="text-end">
                                <a href="{{ route('payment-methods.edit', $paymentMethod) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                                <form action="{{ route('payment-methods.destroy', $paymentMethod) }}" method="POST" class="d-inline" onsubmit="return confirm('Eliminare la modalità di pagamento?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">Nessuna modalità di pagamento configurata.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
