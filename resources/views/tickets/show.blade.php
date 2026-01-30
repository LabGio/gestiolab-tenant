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
                    <h5 class="card-title">Work log</h5>

                    <form class="row g-2 align-items-end" method="POST" action="{{ route('tickets.work-logs.store', $ticket, false) }}">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label">Minuti</label>
                            <input type="number" name="minutes" class="form-control" min="1" max="1440" value="{{ old('minutes', 30) }}" required>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label">Descrizione</label>
                            <input name="description" class="form-control" value="{{ old('description') }}" placeholder="Es: Assistenza, call, bugfix...">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary w-100" type="submit">
                                <i class="bi bi-plus-circle"></i> Registra
                            </button>
                        </div>
                    </form>

                    <hr>

                    @if($ticket->workLogs->isEmpty())
                        <p class="mb-0">Nessun work log registrato.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead>
                                    <tr>
                                        <th>Data</th>
                                        <th>Utente</th>
                                        <th class="text-end">Minuti</th>
                                        <th class="text-end">Inclusi</th>
                                        <th class="text-end">Extra</th>
                                        <th>Note</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($ticket->workLogs->sortByDesc('id') as $wl)
                                        <tr>
                                            <td>{{ $wl->created_at?->format('d/m/Y H:i') }}</td>
                                            <td>{{ $wl->user?->name }}</td>
                                            <td class="text-end">{{ $wl->minutes }}</td>
                                            <td class="text-end">{{ $wl->included_minutes }}</td>
                                            <td class="text-end">{{ $wl->extra_minutes }}</td>
                                            <td>{{ $wl->description }}</td>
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
