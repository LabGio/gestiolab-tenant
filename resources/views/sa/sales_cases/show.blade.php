@extends('sa.layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <div class="text-uppercase small text-muted fw-semibold">Pratica #{{ $salesCase->id }}</div>
        <h1 class="h3 mb-0">{{ $salesCase->title }}</h1>
    </div>
    <a href="{{ route('sa.sales-cases.index') }}" class="btn btn-outline-secondary">Indietro</a>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card sa-card h-100">
            <div class="card-body">
                <div class="mb-3">
                    <div class="small text-muted">Cliente</div>
                    <div class="fw-semibold">{{ $salesCase->customer?->company_name }}</div>
                </div>
                <div class="mb-3">
                    <div class="small text-muted">Prodotto</div>
                    <div class="fw-semibold">{{ $salesCase->product?->name ?? '-' }}</div>
                </div>
                <div class="mb-3">
                    <div class="small text-muted">Stato attuale</div>
                    <span class="badge text-bg-light">{{ $salesCase->status_label }}</span>
                </div>
                <div class="mb-3">
                    <div class="small text-muted">Preventivo corrente</div>
                    <div class="fw-semibold">
                        @if($salesCase->quote)
                            {{ $salesCase->quote->quote_number }} - v{{ $salesCase->quote->version_number ?? 1 }}
                        @else
                            Non ancora creato
                        @endif
                    </div>
                </div>
                <div class="mb-3">
                    <div class="small text-muted">Ordine versione corrente</div>
                    <div class="fw-semibold">{{ $salesCase->quote?->order?->order_number ?? 'Non ancora generato' }}</div>
                </div>
                <div class="mb-3">
                    <div class="small text-muted">Valore atteso</div>
                    <div class="fw-semibold">{{ $salesCase->expected_value ? number_format((float) $salesCase->expected_value, 2, ',', '.') . ' EUR' : '-' }}</div>
                </div>
                <div>
                    <div class="small text-muted">Descrizione</div>
                    <div>{{ $salesCase->description ?: 'Nessuna descrizione.' }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card sa-card mb-3">
            <div class="card-body">
                @if($salesCase->status === \App\Models\SalesCase::STATUS_PENDING)
                    <div class="d-flex gap-2 flex-wrap mb-3">
                        <form method="POST" action="{{ route('sa.sales-cases.accept', $salesCase) }}">
                            @csrf
                            <button type="submit" class="btn btn-success">Accetta pratica</button>
                        </form>

                        <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#rejectSalesCaseForm" aria-expanded="false" aria-controls="rejectSalesCaseForm">
                            Rifiuta pratica
                        </button>
                    </div>

                    <div class="collapse mb-3" id="rejectSalesCaseForm">
                        <form method="POST" action="{{ route('sa.sales-cases.reject', $salesCase) }}" class="border rounded p-3 bg-light">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label">Motivo rifiuto</label>
                                <input type="text" name="result_reason" class="form-control" value="{{ old('result_reason', $salesCase->result_reason) }}" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Note agente</label>
                                <textarea name="agent_notes" rows="4" class="form-control">{{ old('agent_notes', $salesCase->agent_notes) }}</textarea>
                            </div>
                            <button type="submit" class="btn btn-danger">Conferma rifiuto</button>
                        </form>
                    </div>
                @endif

                <form method="POST" action="{{ route('sa.sales-cases.update', $salesCase) }}">
                    @csrf
                    @method('PATCH')

                    <div class="mb-3">
                        <label class="form-label">Stato</label>
                        <select name="status" class="form-select" {{ $salesCase->status === \App\Models\SalesCase::STATUS_PENDING ? 'disabled' : '' }}>
                            @foreach([
                                \App\Models\SalesCase::STATUS_ACCEPTED => 'Accettata',
                                \App\Models\SalesCase::STATUS_IN_PROGRESS => 'In lavorazione',
                                \App\Models\SalesCase::STATUS_ON_HOLD => 'In sospeso',
                                \App\Models\SalesCase::STATUS_WON => 'Chiusa con successo',
                                \App\Models\SalesCase::STATUS_LOST => 'Persa',
                            ] as $status => $label)
                                <option value="{{ $status }}" @selected(old('status', $salesCase->status) === $status)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @if($salesCase->status === \App\Models\SalesCase::STATUS_PENDING)
                            <div class="form-text">Prima devi accettare la pratica.</div>
                        @endif
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Note agente</label>
                        <textarea name="agent_notes" rows="7" class="form-control">{{ old('agent_notes', $salesCase->agent_notes) }}</textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Motivazione stato</label>
                        <input type="text" name="result_reason" class="form-control" value="{{ old('result_reason', $salesCase->result_reason) }}">
                    </div>

                    @if($salesCase->status !== \App\Models\SalesCase::STATUS_PENDING)
                        <div class="alert alert-light border">
                            @if($salesCase->quote)
                                Preventivo corrente: <strong>{{ $salesCase->quote->quote_number }}</strong> (v{{ $salesCase->quote->version_number ?? 1 }}).
                                @if($salesCase->quote->order)
                                    Ordine generato: <strong>{{ $salesCase->quote->order->order_number }}</strong>.
                                @endif
                            @else
                                Preventivo non ancora creato per questa pratica.
                            @endif
                        </div>

                        <div class="d-flex gap-2 flex-wrap mb-3">
                            @if($salesCase->quote)
                                <a href="{{ route('sa.sales-cases.quotes.edit', [$salesCase, $salesCase->quote]) }}" class="btn btn-outline-primary">Nuova versione da corrente</a>
                                <a href="{{ route('sa.sales-cases.quotes.pdf', [$salesCase, $salesCase->quote]) }}" class="btn btn-outline-secondary" target="_blank" rel="noopener">PDF</a>
                                <form method="POST" action="{{ route('sa.sales-cases.quotes.send_pdf_email', [$salesCase, $salesCase->quote]) }}" onsubmit="return confirm('Inviare il PDF del preventivo al cliente via email?')">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-dark">Invia al cliente</button>
                                </form>
                            @elseif(in_array($salesCase->status, [\App\Models\SalesCase::STATUS_ACCEPTED, \App\Models\SalesCase::STATUS_IN_PROGRESS, \App\Models\SalesCase::STATUS_ON_HOLD], true))
                                <a href="{{ route('sa.sales-cases.quotes.create', $salesCase) }}" class="btn btn-outline-primary">Crea preventivo</a>
                            @endif
                        </div>
                    @endif

                    @if($salesCase->status === \App\Models\SalesCase::STATUS_PENDING)
                        <input type="hidden" name="status" value="{{ old('status', $salesCase->status) }}">
                    @endif

                    <button type="submit" class="btn btn-primary" {{ $salesCase->status === \App\Models\SalesCase::STATUS_PENDING ? 'disabled' : '' }}>Salva aggiornamento</button>
                </form>
            </div>
        </div>

        <div class="card sa-card">
            <div class="card-body">
                <div class="small text-muted mb-1">Note amministrazione</div>
                <div>{{ $salesCase->internal_notes ?: 'Nessuna nota interna.' }}</div>
            </div>
        </div>

        <div class="card sa-card mt-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <div class="small text-muted">Storico versioni preventivo</div>
                        <div class="fw-semibold">{{ $salesCase->quotes->count() }} versioni</div>
                    </div>
                </div>

                @if($salesCase->quotes->isEmpty())
                    <div class="text-muted">Nessun preventivo ancora creato per questa pratica.</div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Versione</th>
                                    <th>Numero</th>
                                    <th>Stato</th>
                                    <th>Ordine</th>
                                    <th>Aggiornata</th>
                                    <th class="text-end">Azioni</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($salesCase->quotes as $versionQuote)
                                    <tr>
                                        <td>
                                            <span class="fw-semibold">v{{ $versionQuote->version_number ?? 1 }}</span>
                                            @if((int) $salesCase->current_quote_id === (int) $versionQuote->id)
                                                <span class="badge text-bg-primary ms-1">Corrente</span>
                                            @endif
                                        </td>
                                        <td>{{ $versionQuote->quote_number ?? '—' }}</td>
                                        <td>
                                            @php($statusLabels = ['draft' => 'Bozza', 'sent' => 'Inviato', 'accepted' => 'Accettato', 'rejected' => 'Rifiutato', 'converted' => 'Convertito'])
                                            {{ $statusLabels[$versionQuote->status] ?? $versionQuote->status }}
                                        </td>
                                        <td>{{ $versionQuote->order?->order_number ?? '—' }}</td>
                                        <td>{{ $versionQuote->updated_at?->format('d/m/Y H:i') }}</td>
                                        <td class="text-end">
                                            <div class="d-flex justify-content-end gap-2 flex-wrap">
                                                <a href="{{ route('sa.sales-cases.quotes.edit', [$salesCase, $versionQuote]) }}" class="btn btn-sm btn-outline-primary">Apri</a>
                                                <a href="{{ route('sa.sales-cases.quotes.pdf', [$salesCase, $versionQuote]) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">PDF</a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
