@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $ticketStatusLabels = [
            'open' => 'Aperto',
            'in_progress' => 'In lavorazione',
            'closed' => 'Chiuso',
        ];
    @endphp

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Ticket #{{ $ticket->id }}</h1>
        <div class="d-flex" style="gap: .5rem;">
            @if(app(\App\Services\TenantFeatures::class)->enabled('workorder'))
                <a href="{{ route('tickets.work-order.edit', $ticket) }}" class="btn btn-outline-dark">Gestisci WorkOrder</a>
            @endif
            @if($ticket->invoice)
                <a href="{{ route('invoices.show', $ticket->invoice) }}" class="btn btn-success">Apri Fattura</a>
            @elseif($ticket->status === 'closed')
                <form method="POST" action="{{ route('tickets.invoice.store', $ticket) }}">
                    @csrf
                    <button type="submit" class="btn btn-success">Crea Fattura</button>
                </form>
            @endif
            <a href="{{ route('tickets.edit', $ticket) }}" class="btn btn-warning">Modifica</a>
            <a href="{{ route('tickets.index') }}" class="btn btn-secondary">Indietro</a>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8">
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title">{{ $ticket->title }}</h5>
                    <p class="mb-1"><strong>Cliente:</strong> {{ $ticket->customer?->company_name }}</p>
                    <p class="mb-1"><strong>Stato:</strong> {{ $ticketStatusLabels[$ticket->status] ?? $ticket->status }}</p>
                    <p class="mb-1"><strong>Minuti lavorati:</strong> {{ $ticket->worked_minutes }}</p>
                    <p class="mb-1"><strong>Minuti extra:</strong> {{ $ticket->extra_minutes }}</p>
                    <p class="mb-1"><strong>Minuti differiti:</strong> {{ $ticket->deferred_minutes_total }}</p>
                    <p class="mb-1"><strong>Fattura:</strong>
                        @if($ticket->invoice)
                            <a href="{{ route('invoices.show', $ticket->invoice) }}">
                                {{ $ticket->invoice->invoice_number ?: ('#' . $ticket->invoice->id) }}
                            </a>
                        @else
                            —
                        @endif
                    </p>
                    @if($ticket->description)
                        <hr>
                        <p class="mb-0">{!! nl2br(e($ticket->description)) !!}</p>
                    @endif
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="card-title mb-0">WorkOrder</h5>
                        @if(app(\App\Services\TenantFeatures::class)->enabled('workorder'))
                            <a href="{{ route('tickets.work-order.edit', $ticket) }}" class="btn btn-outline-dark btn-sm">
                                Gestisci WorkOrder
                            </a>
                        @endif
                    </div>

                    @php
                        $workOrder = $ticket->workOrder;
                        $minutes = $workOrder ? (int) $workOrder->timeEntries->sum('minutes') : 0;
                        $hours = floor($minutes / 60);
                        $mins = $minutes % 60;
                    @endphp

                    @if(!$workOrder)
                        <p class="mb-0 text-muted">Nessuna WorkOrder collegata. Verrà creata aprendo “Gestisci WorkOrder”.</p>
                    @else
                        <div class="row g-2 mb-3">
                            <div class="col-md-6"><strong>Stato:</strong> {{ $workOrder->status }}</div>
                            <div class="col-md-6"><strong>Team:</strong> {{ optional($workOrder->team)->name ?: '-' }}</div>
                            <div class="col-md-6"><strong>Operai:</strong>
                                @if($workOrder->workers->count())
                                    {{ $workOrder->workers->pluck('name')->implode(', ') }}
                                @else
                                    -
                                @endif
                            </div>
                            <div class="col-md-6"><strong>Ore totali:</strong> {{ sprintf('%d:%02d', $hours, $mins) }}</div>
                            <div class="col-md-6"><strong>Firma cliente:</strong> {{ $workOrder->signature ? 'Presente' : 'Non presente' }}</div>
                            <div class="col-md-6"><strong>Differiti:</strong> {{ $ticket->deferred_minutes_total }} min</div>
                            <div class="col-12"><strong>Descrizione lavoro:</strong> {{ $workOrder->job_description ?: '-' }}</div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-striped mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th>Operatore</th>
                                        <th>Inizio</th>
                                        <th>Fine</th>
                                        <th class="text-end">Minuti</th>
                                        <th class="text-end">Inclusi</th>
                                        <th class="text-end">Extra</th>
                                        <th class="text-end">Differiti</th>
                                        <th>Note</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($workOrder->timeEntries->sortByDesc('id') as $entry)
                                        <tr>
                                            <td>{{ $entry->worker?->name ?: 'Backoffice / import' }}</td>
                                            <td>{{ $entry->started_at?->format('d/m/Y H:i') ?: '-' }}</td>
                                            <td>{{ $entry->ended_at?->format('d/m/Y H:i') ?: '-' }}</td>
                                            <td class="text-end">{{ $entry->minutes ?? 0 }}</td>
                                            <td class="text-end">{{ $entry->included_minutes ?? 0 }}</td>
                                            <td class="text-end">{{ $entry->extra_minutes ?? 0 }}</td>
                                            <td class="text-end">{{ $entry->deferred_minutes ?? 0 }}</td>
                                            <td>{{ $entry->note ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title">Abbonamento</h5>
                    @if($ticket->subscription)
                        <p class="mb-1"><strong>ID:</strong> {{ $ticket->subscription->id }}</p>
                        <p class="mb-1"><strong>Piano:</strong> {{ $ticket->subscription->subscription?->name }}</p>
                        <p class="mb-1"><strong>Residuo:</strong> {{ $ticket->subscription->remaining_minutes }} min</p>
                        <p class="mb-1"><strong>Limite negativo:</strong> {{ $ticket->subscription->negative_minutes_limit }} min</p>
                        <p class="mb-0"><strong>Stato:</strong> {{ $ticket->subscription->status }}</p>
                    @else
                        <p class="mb-0">Nessun abbonamento associato.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
