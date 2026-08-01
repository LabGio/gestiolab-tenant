@extends('wo.layouts.app')

@section('content')
<div class="wo-page-intro mb-4">
    <div class="d-flex flex-column flex-sm-row justify-content-between gap-3 align-items-sm-end">
        <div>
            <div class="wo-kicker mb-2">Agenda personale</div>
            <h1 class="h3 mb-2">I tuoi impegni</h1>
            <div class="wo-muted">Tieni traccia di interventi, richiami e scadenze personali o condivise.</div>
        </div>
        <a href="{{ route('wo.agenda.create') }}" class="btn btn-warning align-self-start align-self-sm-auto">Nuovo impegno</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="wo-stat"><div class="small wo-muted">Totali</div><div class="wo-stat-value">{{ $agendaSummary['total'] }}</div></div></div>
    <div class="col-6 col-xl-3"><div class="wo-stat"><div class="small wo-muted">Creati da te</div><div class="wo-stat-value">{{ $agendaSummary['owned'] }}</div></div></div>
    <div class="col-6 col-xl-3"><div class="wo-stat"><div class="small wo-muted">Oggi</div><div class="wo-stat-value">{{ $agendaSummary['today'] }}</div></div></div>
    <div class="col-6 col-xl-3"><div class="wo-stat"><div class="small wo-muted">Scaduti</div><div class="wo-stat-value text-danger">{{ $agendaSummary['overdue'] }}</div></div></div>
</div>

<div class="row g-3">
    @forelse($agendaItems as $agendaItem)
        @php $canManage = $agendaItem->canBeManagedByWorker($worker); @endphp
        <div class="col-12">
            <div class="wo-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <div class="wo-kicker mb-1">{{ $agendaItem->scheduledAtForDisplay() }}</div>
                            <div class="small wo-muted mb-2">{{ $agendaItem->timeContextLabel() }}</div>
                            <h2 class="h5 mb-1">{{ $agendaItem->reason }}</h2>
                            <div class="fw-semibold">{{ $agendaItem->customer_display_name ?: 'Cliente non specificato' }}</div>
                        </div>
                        <div class="d-flex flex-column gap-2 align-items-end">
                            <span class="badge {{ $agendaItem->status_badge_class }}">{{ $agendaItem->status_label }}</span>
                            <span class="badge {{ $agendaItem->urgencyBadgeClass() }}">{{ $agendaItem->urgencyLabel() }}</span>
                        </div>
                    </div>

                    @if($agendaItem->notes)
                        <div class="mb-3 wo-muted">{{ \Illuminate\Support\Str::limit($agendaItem->notes, 140) }}</div>
                    @endif

                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="wo-chip">{{ $agendaItem->visibility_label }}</span>
                        <span class="wo-chip">{{ $agendaItem->recurrence_label }}</span>
                        <span class="wo-chip">Reminder: {{ $agendaItem->reminders->pluck('offset_minutes')->map(fn ($value) => \App\Models\AgendaItem::REMINDER_PRESETS[$value] ?? ($value . ' min'))->implode(', ') ?: 'Nessuno' }}</span>
                    </div>

                    @if($canManage)
                        <a href="{{ route('wo.agenda.edit', $agendaItem) }}" class="btn btn-outline-primary btn-sm">Modifica</a>
                    @else
                        <span class="badge text-bg-light">Sola lettura</span>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="alert alert-info wo-alert mb-0">Nessun impegno disponibile.</div>
        </div>
    @endforelse
</div>

<div class="mt-4">{{ $agendaItems->links() }}</div>
@endsection
