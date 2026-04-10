@extends('wo.layouts.app')

@section('content')
<div class="wo-page-intro mb-4">
    <div class="d-flex flex-column flex-sm-row justify-content-between gap-3 align-items-sm-end">
        <div>
            <div class="wo-kicker mb-2">Dashboard personale</div>
            <h1 class="h3 mb-2">Le mie WorkOrder</h1>
            <div class="wo-muted">Visualizza gli interventi assegnati, aggiorna lo stato e registra ore o firma cliente dal telefono.</div>
        </div>
        <div class="wo-chip align-self-start align-self-sm-auto">{{ $workOrders->total() }} assegnate</div>
    </div>
</div>

<div class="row g-3">
    @forelse($workOrders as $wo)
        @php
            $statusClass = \App\Models\WorkOrder::STATUS_BADGE_CLASSES[$wo->status] ?? 'bg-secondary';
        @endphp
        <div class="col-12">
            <a class="wo-card wo-list-card" href="{{ route('wo.work-orders.show', $wo) }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <div class="wo-kicker mb-1">{{ $wo->context_type_label }}</div>
                            <h2 class="h5 mb-1">{{ $wo->context_reference }}</h2>
                            <div class="fw-semibold">{{ $wo->context_customer_name ?: 'Cliente non specificato' }}</div>
                        </div>
                        <span class="badge {{ $statusClass }} wo-status-pill">{{ $wo->status_label }}</span>
                    </div>

                    @if($wo->context_title)
                        <div class="mb-3 wo-muted">{{ $wo->context_title }}</div>
                    @endif

                    <div class="d-flex flex-wrap gap-2">
                        <span class="wo-chip">Team: {{ optional($wo->team)->name ?: '-' }}</span>
                        @if($wo->scheduled_at)
                            <span class="wo-chip">Pianificata: {{ $wo->scheduled_at->format('d/m H:i') }}</span>
                        @endif
                        @if($wo->signature)
                            <span class="wo-chip">Firma presente</span>
                        @endif
                    </div>
                </div>
            </a>
        </div>
    @empty
        <div class="col-12">
            <div class="alert alert-info wo-alert mb-0">Nessuna WorkOrder assegnata.</div>
        </div>
    @endforelse
</div>

<div class="mt-4">
    {{ $workOrders->links() }}
</div>
@endsection
