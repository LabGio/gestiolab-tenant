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
                    <form method="POST" action="{{ route('sa.sales-cases.accept', $salesCase) }}" class="mb-3">
                        @csrf
                        <button type="submit" class="btn btn-success">Accetta pratica</button>
                    </form>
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
                                \App\Models\SalesCase::STATUS_WON => 'Venduta',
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
                        <label class="form-label">Esito / motivazione</label>
                        <input type="text" name="result_reason" class="form-control" value="{{ old('result_reason', $salesCase->result_reason) }}">
                    </div>

                    @if($salesCase->status === \App\Models\SalesCase::STATUS_PENDING)
                        <input type="hidden" name="status" value="{{ old('status', $salesCase->status) }}">
                    @endif

                    <button type="submit" class="btn btn-primary" {{ $salesCase->status === \App\Models\SalesCase::STATUS_PENDING ? 'disabled' : '' }}>Salva aggiornamento</button>
                </form>
            </div>
        </div>

        <div class="card sa-card">
            <div class="card-body">
                <div class="small text-muted mb-1">Note admin</div>
                <div>{{ $salesCase->internal_notes ?: 'Nessuna nota interna.' }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
