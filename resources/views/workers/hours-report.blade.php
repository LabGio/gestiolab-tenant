@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
        <div>
            <h1 class="mb-1">Report ore operai</h1>
            <div class="text-muted">Conteggio ore registrate per intervallo temporale con riepilogo per operaio e dettaglio delle singole voci.</div>
        </div>
        <a href="{{ route('workers.index') }}" class="btn btn-outline-secondary">Torna agli operai</a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('workers.hours-report') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="from_date" class="form-label">Dal</label>
                    <input type="date" id="from_date" name="from_date" class="form-control" value="{{ $filters['from_date'] }}">
                </div>
                <div class="col-md-3">
                    <label for="to_date" class="form-label">Al</label>
                    <input type="date" id="to_date" name="to_date" class="form-control" value="{{ $filters['to_date'] }}">
                </div>
                <div class="col-md-2">
                    <label for="worker_id" class="form-label">Operaio</label>
                    <select id="worker_id" name="worker_id" class="form-select">
                        <option value="">Tutti gli operai</option>
                        @foreach($workers as $worker)
                            <option value="{{ $worker->id }}" {{ (string) $filters['worker_id'] === (string) $worker->id ? 'selected' : '' }}>{{ $worker->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="team_id" class="form-label">Team</label>
                    <select id="team_id" name="team_id" class="form-select">
                        <option value="">Tutti i team</option>
                        @foreach($teams as $team)
                            <option value="{{ $team->id }}" {{ (string) $filters['team_id'] === (string) $team->id ? 'selected' : '' }}>{{ $team->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="status" class="form-label">Stato WorkOrder</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">Tutti gli stati</option>
                        @foreach(\App\Models\WorkOrder::STATUS_LABELS as $statusCode => $statusLabel)
                            <option value="{{ $statusCode }}" {{ $filters['status'] === $statusCode ? 'selected' : '' }}>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-12 d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">Applica</button>
                    <a href="{{ route('workers.hours-report') }}" class="btn btn-outline-secondary">Reset</a>
                    <a href="{{ route('workers.hours-report.export', request()->query()) }}" class="btn btn-outline-success">Esporta CSV</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small mb-2">Operai nel report</div>
                    <div class="fs-4 fw-semibold">{{ $totals['workers_count'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small mb-2">Registrazioni</div>
                    <div class="fs-4 fw-semibold">{{ $totals['entries_count'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small mb-2">Ore totali</div>
                    @php
                        $totalHours = floor($totals['minutes'] / 60);
                        $totalMinutes = $totals['minutes'] % 60;
                    @endphp
                    <div class="fs-4 fw-semibold">{{ sprintf('%d:%02d', $totalHours, $totalMinutes) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small mb-2">Extra / Differite</div>
                    <div class="fw-semibold">{{ $totals['extra_minutes'] }} min / {{ $totals['deferred_minutes'] }} min</div>
                    <div class="text-muted small mt-1">Incluse: {{ $totals['included_minutes'] }} min</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Riepilogo per operaio</h2>
                <span class="text-muted small">Intervallo {{ \Illuminate\Support\Carbon::parse($filters['from_date'])->format('d/m/Y') }} - {{ \Illuminate\Support\Carbon::parse($filters['to_date'])->format('d/m/Y') }}</span>
            </div>

            @if($summary->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Operaio</th>
                                <th class="text-end">Registrazioni</th>
                                <th class="text-end">Ore</th>
                                <th class="text-end">Incluse</th>
                                <th class="text-end">Extra</th>
                                <th class="text-end">Differite</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($summary as $row)
                                @php
                                    $rowHours = floor($row['minutes'] / 60);
                                    $rowMinutes = $row['minutes'] % 60;
                                @endphp
                                <tr>
                                    <td>{{ $row['worker']?->name ?: 'Operaio non disponibile' }}</td>
                                    <td class="text-end">{{ $row['entries_count'] }}</td>
                                    <td class="text-end">{{ sprintf('%d:%02d', $rowHours, $rowMinutes) }}</td>
                                    <td class="text-end">{{ $row['included_minutes'] }}</td>
                                    <td class="text-end">{{ $row['extra_minutes'] }}</td>
                                    <td class="text-end">{{ $row['deferred_minutes'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-muted">Nessuna registrazione trovata nell'intervallo selezionato.</div>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h2 class="h5 mb-3">Dettaglio registrazioni</h2>

            @if($entries->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Operaio</th>
                                <th>WorkOrder</th>
                                <th>Contesto</th>
                                <th>Team</th>
                                <th>Cliente</th>
                                <th class="text-end">Min</th>
                                <th class="text-end">Incluse</th>
                                <th class="text-end">Extra</th>
                                <th class="text-end">Differite</th>
                                <th>Nota</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($entries as $entry)
                                @php
                                    $owner = $entry->workOrder?->workOrderable;
                                    $isTicket = $owner instanceof \App\Models\Ticket;
                                    $ownerLabel = match (true) {
                                        $owner instanceof \App\Models\Ticket => 'Ticket #' . $owner->id,
                                        $owner instanceof \App\Models\Ddt => 'DDT ' . ($owner->ddt_number ?: ('#' . $owner->id)),
                                        default => 'WorkOrder #' . $entry->work_order_id,
                                    };
                                    $ownerCustomer = $owner?->customer?->company_name ?: '—';
                                    $manageUrl = match (true) {
                                        $owner instanceof \App\Models\Ticket => route('tickets.work-order.edit', $owner),
                                        $owner instanceof \App\Models\Ddt => route('ddts.work-order.edit', $owner),
                                        default => null,
                                    };
                                @endphp
                                <tr>
                                    <td>{{ $entry->started_at ? $entry->started_at->format('d/m/Y H:i') : '-' }}</td>
                                    <td>{{ $entry->worker?->name ?: 'Operaio non disponibile' }}</td>
                                    <td>
                                        @if($manageUrl)
                                            <a href="{{ $manageUrl }}" class="text-decoration-none">#{{ $entry->work_order_id }}</a>
                                        @else
                                            #{{ $entry->work_order_id }}
                                        @endif
                                    </td>
                                    <td>{{ $ownerLabel }}</td>
                                    <td>{{ $entry->workOrder?->team?->name ?: '—' }}</td>
                                    <td>{{ $ownerCustomer }}</td>
                                    <td class="text-end">{{ $entry->minutes ?? 0 }}</td>
                                    <td class="text-end">{{ $isTicket ? ($entry->included_minutes ?? 0) : '-' }}</td>
                                    <td class="text-end">{{ $isTicket ? ($entry->extra_minutes ?? 0) : '-' }}</td>
                                    <td class="text-end">{{ $isTicket ? ($entry->deferred_minutes ?? 0) : '-' }}</td>
                                    <td>{{ $entry->note ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-muted">Nessun dettaglio disponibile per i filtri selezionati.</div>
            @endif
        </div>
    </div>
</div>
@endsection
