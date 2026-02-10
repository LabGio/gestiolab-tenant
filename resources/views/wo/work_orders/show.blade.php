@extends('wo.layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h1 class="h4 mb-1">WorkOrder #{{ $workOrder->id }}</h1>
        <div class="text-muted">DDT {{ $workOrder->ddt->ddt_number ?: ('#'.$workOrder->ddt->id) }} — {{ optional($workOrder->ddt->customer)->company_name }}</div>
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
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Timer</h2>

        @if($openEntry)
            <div class="alert alert-success">
                Timer attivo dalle {{ $openEntry->started_at->format('H:i') }}
            </div>
            <form method="POST" action="{{ route('wo.work-orders.time.stop', $workOrder) }}">
                @csrf
                <button class="btn btn-danger w-100" type="submit">Ferma timer</button>
            </form>
        @else
            <form method="POST" action="{{ route('wo.work-orders.time.start', $workOrder) }}">
                @csrf
                <div class="mb-2">
                    <label class="form-label">Nota (opzionale)</label>
                    <input type="text" name="note" class="form-control" placeholder="es. installazione, sopralluogo...">
                </div>
                <button class="btn btn-primary w-100" type="submit">Avvia timer</button>
            </form>
        @endif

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
                            <th>Inizio</th>
                            <th>Fine</th>
                            <th class="text-end">Min</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workOrder->timeEntries as $e)
                            <tr>
                                <td>{{ $e->started_at ? $e->started_at->format('d/m H:i') : '-' }}</td>
                                <td>{{ $e->ended_at ? $e->ended_at->format('d/m H:i') : '-' }}</td>
                                <td class="text-end">{{ $e->minutes ?? '-' }}</td>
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
