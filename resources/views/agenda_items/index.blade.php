@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Agenda impegni</h1>
            <div class="text-muted">Gestisci impegni, visibilita e reminder per admin, agenti e operai.</div>
        </div>
        <a href="{{ route('agenda-items.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle me-1"></i> Nuovo impegno
        </a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">Totali</div>
                    <div class="fs-3 fw-bold">{{ $agendaSummary['total'] }}</div>
                    <div class="small text-muted">Aperti: {{ $agendaSummary['open'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0 h-100 border-warning-subtle">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">Oggi</div>
                    <div class="fs-3 fw-bold text-warning-emphasis">{{ $agendaSummary['today'] }}</div>
                    <div class="small text-muted">Impegni in giornata</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0 h-100 border-info-subtle">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">Imminenti</div>
                    <div class="fs-3 fw-bold text-info-emphasis">{{ $agendaSummary['soon'] }}</div>
                    <div class="small text-muted">Entro 24 ore</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0 h-100 border-danger-subtle">
                <div class="card-body">
                    <div class="text-muted small text-uppercase">Scaduti</div>
                    <div class="fs-3 fw-bold text-danger-emphasis">{{ $agendaSummary['overdue'] }}</div>
                    <div class="small text-muted">Da recuperare</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="status" class="form-label">Stato</label>
                    <select name="status" id="status" class="form-select">
                        <option value="">Tutti</option>
                        @foreach($statusLabels as $status => $label)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="visibility_scope" class="form-label">Visibilita</label>
                    <select name="visibility_scope" id="visibility_scope" class="form-select">
                        <option value="">Tutte</option>
                        @foreach($visibilityLabels as $scope => $label)
                            <option value="{{ $scope }}" @selected(($filters['visibility_scope'] ?? '') === $scope)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="customer" class="form-label">Cliente</label>
                    <input type="text" name="customer" id="customer" class="form-control" value="{{ $filters['customer'] ?? '' }}">
                </div>
                <div class="col-md-4">
                    <label for="from_date" class="form-label">Dal</label>
                    <input type="text" name="from_date" id="from_date" class="form-control js-agenda-date-picker" value="{{ $filters['from_date'] ?? '' }}" autocomplete="off">
                </div>
                <div class="col-md-4">
                    <label for="to_date" class="form-label">Al</label>
                    <input type="text" name="to_date" id="to_date" class="form-control js-agenda-date-picker" value="{{ $filters['to_date'] ?? '' }}" autocomplete="off">
                </div>
                <div class="col-md-4 d-flex align-items-end gap-2">
                    <button class="btn btn-outline-primary" type="submit">Filtra</button>
                    <a href="{{ route('agenda-items.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead>
                <tr>
                    <th>Quando</th>
                    <th>Cliente</th>
                    <th>Motivo</th>
                    <th>Visibilita</th>
                    <th>Reminder</th>
                    <th>Creato da</th>
                    <th class="text-end">Azioni</th>
                </tr>
            </thead>
            <tbody>
                @forelse($agendaItems as $agendaItem)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $agendaItem->scheduledAtForDisplay() }}</div>
                            <div class="small text-muted">{{ $agendaItem->timeContextLabel() }}</div>
                            @if($agendaItem->due_at)
                                <div class="small text-muted">Scadenza {{ $agendaItem->dueAtForDisplay() }}</div>
                            @endif
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                <span class="badge {{ $agendaItem->status_badge_class }}">{{ $agendaItem->status_label }}</span>
                                <span class="badge {{ $agendaItem->urgencyBadgeClass() }}">{{ $agendaItem->urgencyLabel() }}</span>
                            </div>
                        </td>
                        <td>{{ $agendaItem->customer_display_name ?: '-' }}</td>
                        <td>
                            <div class="fw-semibold">{{ $agendaItem->reason }}</div>
                            @if($agendaItem->notes)
                                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($agendaItem->notes, 90) }}</div>
                            @endif
                        </td>
                        <td>
                            <div>{{ $agendaItem->visibility_label }}</div>
                            <div class="small text-muted">Ripete: {{ $agendaItem->recurrence_label }}</div>
                            @if($agendaItem->assignedAgent)
                                <div class="small text-muted">Agente: {{ $agendaItem->assignedAgent->name }}</div>
                            @endif
                            @if($agendaItem->assignedWorker)
                                <div class="small text-muted">Operaio: {{ $agendaItem->assignedWorker->name }}</div>
                            @endif
                        </td>
                        <td>
                            <div class="small">Login: {{ $agendaItem->send_login_alert ? 'Si' : 'No' }}</div>
                            <div class="small">Mail: {{ $agendaItem->send_email ? 'Si' : 'No' }}</div>
                            <div class="small text-muted">{{ $agendaItem->reminders->pluck('offset_minutes')->map(fn ($value) => $reminderPresets[$value] ?? ($value . ' min'))->implode(', ') ?: 'Nessuno' }}</div>
                        </td>
                        <td>
                            @php $creator = $agendaItem->createdBy; @endphp
                            {{ $creator?->name ?? '-' }}
                            @if($agendaItem->created_by_type)
                                <div class="small text-muted">{{ class_basename($agendaItem->created_by_type) }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('agenda-items.edit', $agendaItem) }}" class="btn btn-sm btn-outline-primary">Modifica</a>
                            <form method="POST" action="{{ route('agenda-items.destroy', $agendaItem) }}" class="d-inline" onsubmit="return confirm('Eliminare questo impegno?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Nessun impegno presente.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-3">{{ $agendaItems->links() }}</div>
</div>
@endsection

@push('scripts')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>
<script>
    (() => {
        if (typeof flatpickr !== 'function') {
            return;
        }

        document.querySelectorAll('.js-agenda-date-picker').forEach((element) => {
            if (element.dataset.flatpickrInitialized === 'true') {
                return;
            }

            flatpickr(element, {
                altInput: true,
                altFormat: 'd/m/Y',
                dateFormat: 'Y-m-d',
                allowInput: true,
                locale: 'it',
                defaultDate: element.value || null,
            });

            element.dataset.flatpickrInitialized = 'true';
        });
    })();
</script>
@endpush
