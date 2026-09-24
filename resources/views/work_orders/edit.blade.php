@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $isReadOnly = $workOrder->isClosed();
        $editableStatuses = \App\Models\WorkOrder::editableStatusLabels();
    @endphp
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1>WorkOrder</h1>
            <div class="text-muted">{{ $ownerTypeLabel }} {{ $ownerReference }} — {{ $ownerCustomerName ?: '—' }}</div>
            @if($ownerTitle)
                <div class="text-muted small">{{ $ownerTitle }}</div>
            @endif
        </div>
        <div class="d-flex gap-2">
            @if($workOrder->canBeClosed())
                <form method="POST" action="{{ route('work-orders.close', $workOrder) }}" onsubmit="return confirm('Chiudere questa WorkOrder? Da questo momento sara solo consultabile finche non verra riaperta.')">
                    @csrf
                    <button type="submit" class="btn btn-outline-dark">Chiudi WorkOrder</button>
                </form>
            @elseif($workOrder->canBeReopened())
                <form method="POST" action="{{ route('work-orders.reopen', $workOrder) }}">
                    @csrf
                    <button type="submit" class="btn btn-warning">Riapri WorkOrder</button>
                </form>
            @endif
            <a href="{{ $backUrl }}" class="btn btn-secondary">{{ $backLabel }}</a>
        </div>
    </div>

    @if($isReadOnly)
        <div class="alert alert-warning d-flex justify-content-between align-items-start gap-3">
            <div>
                <strong>WorkOrder chiusa.</strong> Admin e operaio possono consultarla, ma non aggiornarla.
                Se la chiusura e stata fatta per errore, usa il pulsante <strong>Riapri WorkOrder</strong>.
            </div>
            <span class="badge bg-dark">Solo lettura</span>
        </div>
    @elseif($workOrder->canBeClosed())
        <div class="alert alert-info">
            Questa WorkOrder e firmata e pronta per la chiusura finale. Dopo la chiusura restera visibile ma non piu modificabile finche non verra riaperta.
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="{{ $updateUrl }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Stato</label>
                                <select name="status" class="form-select" required {{ $isReadOnly ? 'disabled' : '' }}>
                                    @foreach($editableStatuses as $code => $label)
                                        <option value="{{ $code }}" {{ old('status', $workOrder->status) === $code ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @if($isReadOnly)
                                    <div class="form-text text-warning">Stato bloccato finche la WorkOrder non viene riaperta.</div>
                                @endif
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Team</label>
                                <select name="team_id" class="form-select" {{ $isReadOnly ? 'disabled' : '' }}>
                                    <option value="">-</option>
                                    @foreach($teams as $t)
                                        <option value="{{ $t->id }}" {{ (string)old('team_id', $workOrder->team_id) === (string)$t->id ? 'selected' : '' }}>
                                            {{ $t->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Operai assegnati</label>
                                @php
                                    $sel = collect(old('worker_ids', $workOrder->workers->pluck('id')->all()));
                                @endphp
                                <select name="worker_ids[]" class="form-select" multiple size="8" {{ $isReadOnly ? 'disabled' : '' }}>
                                    @foreach($workers as $w)
                                        <option value="{{ $w->id }}" {{ $sel->contains($w->id) ? 'selected' : '' }}>
                                            {{ $w->name }} ({{ $w->email }})
                                        </option>
                                    @endforeach
                                </select>
                                <div class="form-text">Gli operai vedono la WorkOrder se sono assegnati direttamente o se fanno parte del team selezionato.</div>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Descrizione lavoro</label>
                                <textarea name="job_description" class="form-control" rows="3" {{ $isReadOnly ? 'readonly' : '' }}>{{ old('job_description', $workOrder->job_description) }}</textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Note interne</label>
                                <textarea name="internal_notes" class="form-control" rows="3" {{ $isReadOnly ? 'readonly' : '' }}>{{ old('internal_notes', $workOrder->internal_notes) }}</textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Note cliente</label>
                                <textarea name="customer_notes" class="form-control" rows="3" {{ $isReadOnly ? 'readonly' : '' }}>{{ old('customer_notes', $workOrder->customer_notes) }}</textarea>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Pianificata</label>
                                <input type="text" id="scheduled_at" name="scheduled_at" class="form-control" value="{{ old('scheduled_at', $workOrder->scheduled_at ? $workOrder->scheduled_at->format('Y-m-d H:i') : '') }}" {{ $isReadOnly ? 'readonly' : '' }}>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Inizio</label>
                                <input type="text" id="started_at" name="started_at" class="form-control" value="{{ old('started_at', $workOrder->started_at ? $workOrder->started_at->format('Y-m-d H:i') : '') }}" {{ $isReadOnly ? 'readonly' : '' }}>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Fine</label>
                                <input type="text" id="completed_at" name="completed_at" class="form-control" value="{{ old('completed_at', $workOrder->completed_at ? $workOrder->completed_at->format('Y-m-d H:i') : '') }}" {{ $isReadOnly ? 'readonly' : '' }}>
                            </div>
                        </div>

                        <div class="mt-3 d-flex gap-2">
                            @unless($isReadOnly)
                                <button type="submit" class="btn btn-primary">Salva</button>
                            @endunless
                            <a href="{{ $backUrl }}" class="btn btn-outline-secondary">Chiudi</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Riepilogo</h5>
                    <p class="mb-1"><strong>Ore totali:</strong>
                        @php
                            $h = floor($totalMinutes / 60);
                            $m = $totalMinutes % 60;
                        @endphp
                        {{ sprintf('%d:%02d', $h, $m) }}
                    </p>
                    @if($showBillingColumns)
                        <p class="mb-1"><strong>Extra:</strong> {{ (int) $activeTimeEntries->sum('extra_minutes') }} min</p>
                        <p class="mb-1"><strong>Differiti:</strong> {{ (int) $activeTimeEntries->sum('deferred_minutes') }} min</p>
                    @endif
                    <p class="mb-1"><strong>Firma:</strong> {{ $workOrder->signature ? 'Presente' : 'Non presente' }}</p>
                    @if($workOrder->closed_at)
                        <p class="mb-1"><strong>Ultima chiusura:</strong> {{ $workOrder->closed_at->format('d/m/Y H:i') }}</p>
                        <p class="mb-1"><strong>Chiusa da:</strong> {{ $workOrder->closedBy?->name ?: $workOrder->closedBy?->email ?: 'Utente non disponibile' }}</p>
                    @endif
                    @if($workOrder->reopened_at)
                        <p class="mb-1"><strong>Ultima riapertura:</strong> {{ $workOrder->reopened_at->format('d/m/Y H:i') }}</p>
                        <p class="mb-1"><strong>Riaperta da:</strong> {{ $workOrder->reopenedBy?->name ?: $workOrder->reopenedBy?->email ?: 'Utente non disponibile' }}</p>
                    @endif
                    @if($workOrder->signature)
                        <p class="mb-0"><strong>Firmato da:</strong> {{ $workOrder->signature->signed_by_name }} ({{ $workOrder->signature->signed_at ? $workOrder->signature->signed_at->format('d/m/Y H:i') : '' }})</p>
                        @php
                            $sigUrl = $workOrder->signature->signature_path ? route('work-orders.signature-image', $workOrder) : null;
                        @endphp
                        @if($sigUrl)
                            <div class="mt-2">
                                <img src="{{ $sigUrl }}" alt="Firma" class="img-fluid" style="max-height:160px; border:1px solid #eee;">
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <h5 class="card-title">Ore</h5>
                    @if($activeTimeEntries->count())
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th>Operatore</th>
                                        <th>Inizio</th>
                                        <th>Fine</th>
                                        <th class="text-end">Min</th>
                                        @if($showBillingColumns)
                                            <th class="text-end">Inc.</th>
                                            <th class="text-end">Extra</th>
                                            <th class="text-end">Diff.</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($activeTimeEntries as $e)
                                        <tr>
                                            <td>{{ optional($e->worker)->name ?: 'Backoffice / import' }}</td>
                                            <td>{{ $e->started_at ? $e->started_at->format('d/m/Y H:i') : '-' }}</td>
                                            <td>{{ $e->ended_at ? $e->ended_at->format('d/m/Y H:i') : '-' }}</td>
                                            <td class="text-end">{{ $e->minutes ?? '-' }}</td>
                                            @if($showBillingColumns)
                                                <td class="text-end">{{ $e->included_minutes ?? 0 }}</td>
                                                <td class="text-end">{{ $e->extra_minutes ?? 0 }}</td>
                                                <td class="text-end">{{ $e->deferred_minutes ?? 0 }}</td>
                                            @endif
                                        </tr>
                                        @if($e->note)
                                            <tr>
                                                <td colspan="{{ $showBillingColumns ? 7 : 4 }}" class="text-muted small">{{ $e->note }}</td>
                                            </tr>
                                        @endif
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="mb-0 text-muted">Nessuna registrazione ancora presente.</p>
                    @endif

                    @if($deletedTimeEntries->count())
                        <hr>
                        <h6 class="mb-3">Registrazioni eliminate</h6>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Operatore</th>
                                        <th>Inizio</th>
                                        <th>Fine</th>
                                        <th class="text-end">Min</th>
                                        <th>Eliminata il</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($deletedTimeEntries as $e)
                                        <tr class="table-light">
                                            <td>
                                                {{ optional($e->worker)->name ?: 'Backoffice / import' }}
                                                <span class="badge bg-secondary ms-2">Eliminata</span>
                                            </td>
                                            <td>{{ $e->started_at ? $e->started_at->format('d/m/Y H:i') : '-' }}</td>
                                            <td>{{ $e->ended_at ? $e->ended_at->format('d/m/Y H:i') : '-' }}</td>
                                            <td class="text-end">{{ $e->minutes ?? '-' }}</td>
                                            <td>{{ $e->deleted_at ? $e->deleted_at->format('d/m/Y H:i') : '-' }}</td>
                                        </tr>
                                        @if($e->note)
                                            <tr>
                                                <td colspan="5" class="text-muted small">{{ $e->note }}</td>
                                            </tr>
                                        @endif
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                        <h5 class="card-title mb-0">Log modifiche operai</h5>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#timeEntryAuditLogsCollapse" aria-expanded="false" aria-controls="timeEntryAuditLogsCollapse">
                                Mostra/Nascondi
                            </button>
                            <a href="{{ route('audit.detailed', ['model_type' => \App\Models\WorkOrderTimeEntry::class, 'actor_type' => \App\Models\Worker::class, 'work_order_id' => $workOrder->id]) }}" class="btn btn-outline-secondary btn-sm">Apri audit completo</a>
                        </div>
                    </div>

                    <div class="collapse" id="timeEntryAuditLogsCollapse">
                        @if($timeEntryAuditLogs->count())
                            <div class="d-grid gap-3">
                                @foreach($timeEntryAuditLogs as $log)
                                    @php
                                        $payload = is_array($log->context) ? ($log->context['data'] ?? []) : [];
                                        $actor = is_array($log->context) ? ($log->context['actor'] ?? []) : [];
                                        $changes = is_array($payload['changes'] ?? null) ? $payload['changes'] : [];
                                        $before = is_array($payload['before'] ?? null) ? $payload['before'] : [];
                                        $actionLabel = match ($log->message) {
                                            'workorder.time_entry.created' => 'Creazione registrazione',
                                            'workorder.time_entry.updated' => 'Modifica registrazione',
                                            'workorder.time_entry.deleted' => 'Eliminazione registrazione',
                                            'db.model.created' => 'Create model event',
                                            'db.model.updated' => 'Update model event',
                                            'db.model.deleted' => 'Delete model event',
                                            default => $log->message,
                                        };
                                    @endphp
                                    <div class="border rounded-3 p-3">
                                        <div class="d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <div class="fw-semibold">{{ $actionLabel }}</div>
                                                <div class="small text-muted">
                                                    {{ optional($log->created_at)->format('d/m/Y H:i:s') }}
                                                    · {{ $actor['name'] ?? $actor['email'] ?? $log->actor_email ?? 'Operatore non disponibile' }}
                                                </div>
                                            </div>
                                            <span class="badge text-bg-secondary">{{ $log->level }}</span>
                                        </div>

                                        @if(!empty($changes))
                                            <div class="small mt-2">
                                                @foreach($changes as $field => $change)
                                                    <div><strong>{{ $field }}</strong>: {{ $change['old'] ?? '—' }} → {{ $change['new'] ?? '—' }}</div>
                                                @endforeach
                                            </div>
                                        @elseif(!empty($before))
                                            <div class="small mt-2 text-muted">
                                                Registrazione rimossa: {{ $before['started_at'] ?? '—' }} · {{ $before['minutes'] ?? '—' }} min · {{ $before['note'] ?? 'Nessuna nota' }}
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="mb-0 text-muted">Nessuna modifica operaio registrata per questa WorkOrder.</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="alert alert-info mt-3 mb-0">
                Portale operai: <a href="{{ route('wo.login') }}" target="_blank" rel="noopener">{{ route('wo.login') }}</a>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof flatpickr !== 'function') return;

        ['#scheduled_at', '#started_at', '#completed_at'].forEach(function(sel) {
            var el = document.querySelector(sel);
            if (!el) return;

            flatpickr(sel, {
                enableTime: true,
                time_24hr: true,
                minuteIncrement: 5,
                altInput: true,
                altFormat: 'd/m/Y H:i',
                dateFormat: 'Y-m-d H:i',
                allowInput: true,
                locale: 'it',
                defaultDate: el.value || null
            });
        });
    });
</script>
@endsection
