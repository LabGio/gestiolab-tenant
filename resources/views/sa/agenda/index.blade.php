@extends('sa.layouts.app')

@section('content')
<section class="sa-hero mb-4">
    <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
        <div>
            <div class="text-uppercase small text-muted fw-semibold">Agenda personale</div>
            <h1 class="h3 mb-1">Impegni di {{ $agent->name }}</h1>
            <div class="text-muted">Crea nuovi impegni commerciali e aggiorna solo quelli che ti appartengono.</div>
        </div>
        <div>
            <a href="{{ route('sa.agenda.create') }}" class="btn btn-warning">Nuovo impegno</a>
        </div>
    </div>
</section>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="card sa-card"><div class="card-body py-3"><div class="small text-muted">Totali</div><div class="fs-4 fw-semibold">{{ $agendaSummary['total'] }}</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card sa-card"><div class="card-body py-3"><div class="small text-muted">Creati da te</div><div class="fs-4 fw-semibold">{{ $agendaSummary['owned'] }}</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card sa-card"><div class="card-body py-3"><div class="small text-muted">Oggi</div><div class="fs-4 fw-semibold">{{ $agendaSummary['today'] }}</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card sa-card"><div class="card-body py-3"><div class="small text-muted">Scaduti</div><div class="fs-4 fw-semibold text-danger">{{ $agendaSummary['overdue'] }}</div></div></div></div>
</div>

<div class="row g-3">
    @forelse($agendaItems as $agendaItem)
        @php $canManage = $agendaItem->canBeManagedByAgent($agent); @endphp
        <div class="col-12">
            <div class="card sa-card">
                <div class="card-body">
                    <div class="d-flex flex-column flex-md-row justify-content-between gap-3">
                        <div>
                            <div class="small text-muted">{{ $agendaItem->scheduledAtForDisplay() }}</div>
                            <div class="small text-muted">{{ $agendaItem->timeContextLabel() }}</div>
                            <h2 class="h5 mb-1">{{ $agendaItem->reason }}</h2>
                            <div class="fw-semibold">{{ $agendaItem->customer_display_name ?: 'Cliente non specificato' }}</div>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <span class="badge {{ $agendaItem->status_badge_class }}">{{ $agendaItem->status_label }}</span>
                                <span class="badge {{ $agendaItem->urgencyBadgeClass() }}">{{ $agendaItem->urgencyLabel() }}</span>
                                <span class="badge text-bg-light">{{ $agendaItem->visibility_label }}</span>
                                <span class="badge text-bg-light">{{ $agendaItem->recurrence_label }}</span>
                            </div>
                            @if($agendaItem->notes)
                                <div class="mt-2 text-muted">{{ \Illuminate\Support\Str::limit($agendaItem->notes, 140) }}</div>
                            @endif
                        </div>
                        <div class="text-md-end">
                            <div class="small text-muted mb-2">Reminder: {{ $agendaItem->reminders->pluck('offset_minutes')->map(fn ($value) => \App\Models\AgendaItem::REMINDER_PRESETS[$value] ?? ($value . ' min'))->implode(', ') ?: 'Nessuno' }}</div>
                            @if($canManage)
                                <a href="{{ route('sa.agenda.edit', $agendaItem) }}" class="btn btn-outline-primary btn-sm">Modifica</a>
                            @else
                                <span class="badge text-bg-light">Sola lettura</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="alert alert-info mb-0">Nessun impegno disponibile.</div>
        </div>
    @endforelse
</div>

<div class="mt-4">{{ $agendaItems->links() }}</div>
@endsection
