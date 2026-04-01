@extends('wo.layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h1 class="h4 mb-1">WorkOrder #{{ $workOrder->id }}</h1>
        <div class="text-muted">{{ $workOrder->context_type_label }} {{ $workOrder->context_reference }} — {{ $workOrder->context_customer_name ?: '—' }}</div>
        @if($workOrder->context_title)
            <div class="text-muted small">{{ $workOrder->context_title }}</div>
        @endif
    </div>
    <a href="{{ route('wo.work-orders.index') }}" class="btn btn-outline-secondary btn-sm">Indietro</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="row g-2">
            <div class="col-6"><strong>Stato:</strong> {{ $workOrder->status }}</div>
            <div class="col-6"><strong>Team:</strong> {{ optional($workOrder->team)->name ?: '-' }}</div>
            <div class="col-12"><strong>Descrizione:</strong> {{ $workOrder->job_description ?: '-' }}</div>
            <div class="col-12"><strong>Note cliente:</strong> {{ $workOrder->customer_notes ?: '-' }}</div>
            <div class="col-12"><strong>Ore totali WO:</strong>
                @php
                    $h = floor($totalMinutes / 60);
                    $m = $totalMinutes % 60;
                @endphp
                {{ sprintf('%d:%02d', $h, $m) }}
            </div>
            <div class="col-12"><strong>Firma:</strong> {{ $workOrder->signature ? 'Presente' : 'Non presente' }}</div>
            @if($workOrder->workOrderable instanceof \App\Models\Ticket)
                <div class="col-6"><strong>Extra:</strong> {{ (int) $workOrder->timeEntries()->sum('extra_minutes') }} min</div>
                <div class="col-6"><strong>Differiti:</strong> {{ (int) $workOrder->timeEntries()->sum('deferred_minutes') }} min</div>
            @endif
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Registra tempo</h2>

        @php
            $defaultStartedTime = old('started_time', now()->startOfMinute()->format('H:i'));
        @endphp

        <form method="POST" action="{{ route('wo.work-orders.time.store', $workOrder) }}">
            @csrf
            <div class="mb-2">
                <label class="form-label">Ora inizio</label>
                <input type="time" name="started_time" class="form-control" value="{{ $defaultStartedTime }}" step="300" required>
            </div>
            <div class="mb-2">
                <label class="form-label">Durata (ore)</label>
                <input type="number" name="duration_hours" class="form-control" value="{{ old('duration_hours') }}" min="0.5" step="0.5" inputmode="decimal" required>
                <div class="form-text">Inserisci le ore in formato numerico, anche mezze ore, ad esempio 0.5, 1, 1.5, 2.</div>
            </div>
            <div class="mb-2">
                <label class="form-label">Nota (opzionale)</label>
                <input type="text" name="note" class="form-control" value="{{ old('note') }}" placeholder="es. installazione, sopralluogo...">
            </div>
            <button class="btn btn-primary w-100" type="submit">Salva registrazione</button>
        </form>

        <div class="mt-3">
            <a href="{{ route('wo.work-orders.signature', $workOrder) }}" class="btn btn-outline-dark w-100">Firma cliente</a>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h2 class="h6">Le mie registrazioni</h2>
        @if($workOrder->timeEntries->count())
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Operatore</th>
                            <th>Inizio</th>
                            <th>Fine</th>
                            <th class="text-end">Min</th>
                            @if($workOrder->workOrderable instanceof \App\Models\Ticket)
                                <th class="text-end">Extra</th>
                                <th class="text-end">Differiti</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workOrder->timeEntries as $e)
                            <tr>
                                <td>{{ $e->worker?->name ?: 'Backoffice / import' }}</td>
                                <td>{{ $e->started_at ? $e->started_at->format('d/m H:i') : '-' }}</td>
                                <td>{{ $e->ended_at ? $e->ended_at->format('d/m H:i') : '-' }}</td>
                                <td class="text-end">{{ $e->minutes ?? '-' }}</td>
                                @if($workOrder->workOrderable instanceof \App\Models\Ticket)
                                    <td class="text-end">{{ $e->extra_minutes ?? 0 }}</td>
                                    <td class="text-end">{{ $e->deferred_minutes ?? 0 }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-muted">Nessuna registrazione.</div>
        @endif
    </div>
</div>
@endsection
