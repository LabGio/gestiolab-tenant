@extends('wo.layouts.app')

@section('content')
@php
    $statusLabels = ['draft' => 'Bozza', 'confirmed' => 'Confermato', 'sent' => 'Inviato', 'delivered' => 'Consegnato'];
@endphp

<div class="wo-page-intro mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
        <div>
            <div class="wo-kicker mb-2">Documenti intervento</div>
            <h1 class="h3 mb-1">DDT WorkOrder #{{ $workOrder->id }}</h1>
            <div class="fw-semibold">{{ $workOrder->context_customer_name ?: 'Cliente non specificato' }}</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('wo.work-orders.show', $workOrder) }}" class="btn btn-outline-secondary btn-sm">Indietro</a>
            @unless($workOrder->isClosed())
                <a href="{{ route('wo.work-orders.ddts.create', $workOrder) }}" class="btn btn-primary btn-sm">Nuovo DDT</a>
            @endunless
        </div>
    </div>
</div>

@if($workOrder->isClosed())
    <div class="alert alert-warning wo-alert">WorkOrder chiusa: i DDT restano consultabili, ma non modificabili.</div>
@endif

<div class="row g-3">
    @forelse($workOrder->ddts as $ddt)
        <div class="col-12">
            <div class="wo-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between gap-3 align-items-start mb-3">
                        <div>
                            <div class="wo-kicker mb-1">DDT</div>
                            <h2 class="h5 mb-1">{{ $ddt->ddt_number ?: ('#' . $ddt->id) }}</h2>
                            <div class="wo-muted">{{ $ddt->ddt_date ? $ddt->ddt_date->format('d/m/Y') : '-' }} · EUR {{ number_format((float) $ddt->total, 2, ',', '.') }}</div>
                        </div>
                        <span class="wo-chip">{{ $statusLabels[$ddt->status] ?? $ddt->status }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('wo.work-orders.ddts.pdf', [$workOrder, $ddt]) }}" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">PDF</a>
                        @unless($workOrder->isClosed())
                            @if(empty($ddt->invoice_id) && !$ddt->isReadOnly())
                                <a href="{{ route('wo.work-orders.ddts.edit', [$workOrder, $ddt]) }}" class="btn btn-outline-secondary btn-sm">Gestisci</a>
                            @endif
                        @endunless
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="alert alert-info wo-alert mb-0">Nessun DDT associato a questa WorkOrder.</div>
        </div>
    @endforelse
</div>
@endsection
