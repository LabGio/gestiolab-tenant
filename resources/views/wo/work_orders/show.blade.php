@extends('wo.layouts.app')

@section('content')
@php
    $workerStatuses = array_intersect_key(
        \App\Models\WorkOrder::STATUS_LABELS,
        array_flip(\App\Models\WorkOrder::WORKER_MANAGEABLE_STATUSES)
    );
    $statusClass = \App\Models\WorkOrder::STATUS_BADGE_CLASSES[$workOrder->status] ?? 'bg-secondary';
    $signatureUrl = $workOrder->signature?->signature_path
        ? route('wo.work-orders.signature-image', $workOrder) . '?v=' . ($workOrder->signature->updated_at?->timestamp ?? time())
        : null;
    $draftKey = 'wo-time-draft-' . $workOrder->id;
    $isClosed = $workOrder->isClosed();
    $editingEntryId = (int) old('edit_entry_id', 0);
    $timeEntryColspan = $workOrder->workOrderable instanceof \App\Models\Ticket ? 7 : 5;
    $lastTimeEntry = $workOrder->timeEntries->sortByDesc(fn($e) => $e->started_at ?? $e->created_at)->first();
    $customerEmail = trim((string) ($workOrder->workOrderable?->customer?->email ?? ''));
@endphp

<div class="wo-page-intro mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <span class="wo-chip">{{ $workOrder->context_type_label }}</span>
                <span class="badge {{ $statusClass }} wo-status-pill">{{ $workOrder->status_label }}</span>
            </div>
            <h1 class="h3 mb-1">WorkOrder #{{ $workOrder->id }} · {{ $workOrder->context_reference }}</h1>
            <div class="fw-semibold">{{ $workOrder->context_customer_name ?: 'Cliente non specificato' }}</div>
            @if($workOrder->context_title)
                <div class="wo-muted mt-2">{{ $workOrder->context_title }}</div>
            @endif
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('wo.work-orders.index') }}" class="btn btn-outline-secondary btn-sm">Indietro</a>
            <a href="{{ route('wo.work-orders.pdf', $workOrder) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">Stampa WorkOrder</a>
            @if($lastTimeEntry)
                <a href="{{ route('wo.work-orders.time.pdf', [$workOrder, $lastTimeEntry]) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">Stampa ultima registrazione</a>
            @endif
            @if($isClosed)
                <form method="POST" action="{{ route('wo.work-orders.reopen', $workOrder) }}">
                    @csrf
                    <button type="submit" class="btn btn-warning btn-sm">Riapri</button>
                </form>

            @endif
        </div>
    </div>
</div>

@if($isClosed)
    <div class="alert alert-warning mb-4">
        <strong>WorkOrder chiusa.</strong> Puoi consultare tutti i dati, ma non puoi registrare ore, cambiare stato o aggiornare la firma.
        Se la chiusura e stata fatta per errore, usa <strong>Riapri</strong> per sbloccarla.
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="wo-stat">
            <div class="wo-kicker mb-2">Ore totali</div>
            <div class="wo-stat-value">
                @php
                    $h = floor($totalMinutes / 60);
                    $m = $totalMinutes % 60;
                @endphp
                {{ sprintf('%d:%02d', $h, $m) }}
            </div>
            <div class="wo-muted small mt-1">Somma registrazioni del work order</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="wo-stat">
            <div class="wo-kicker mb-2">Team</div>
            <div class="wo-stat-value">{{ optional($workOrder->team)->name ?: '-' }}</div>
            <div class="wo-muted small mt-1">Assegnazione attuale</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="wo-stat">
            <div class="wo-kicker mb-2">Firma</div>
            <div class="wo-stat-value">{{ $workOrder->signature ? 'Presente' : 'Assente' }}</div>
            <div class="wo-muted small mt-1">Cliente {{ $workOrder->signature ? 'già firmato' : 'ancora da firmare' }}</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="wo-stat">
            <div class="wo-kicker mb-2">Chiusura workflow</div>
            <div class="wo-stat-value">{{ $workOrder->closed_at ? $workOrder->closed_at->format('d/m H:i') : 'Non chiusa' }}</div>
            <div class="wo-muted small mt-1">Lock finale della WorkOrder</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="wo-card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <div class="wo-kicker mb-1">Dettagli lavoro</div>
                        <h2 class="h5 mb-0">Contesto intervento</h2>
                    </div>
                    <span class="wo-chip">{{ $workOrder->scheduled_at ? 'Pianificata ' . $workOrder->scheduled_at->format('d/m H:i') : 'Non pianificata' }}</span>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <div class="wo-kicker mb-1">Descrizione</div>
                        <div>{{ $workOrder->job_description ?: 'Nessuna descrizione disponibile.' }}</div>
                    </div>
                    <div class="col-12">
                        <div class="wo-kicker mb-1">Note cliente</div>
                        <div>{{ $workOrder->customer_notes ?: 'Nessuna nota cliente.' }}</div>
                    </div>
                    @if($workOrder->workOrderable instanceof \App\Models\Ticket)
                        <div class="col-6">
                            <div class="wo-kicker mb-1">Extra</div>
                            <div>{{ (int) $workOrder->timeEntries()->sum('extra_minutes') }} min</div>
                        </div>
                        <div class="col-6">
                            <div class="wo-kicker mb-1">Differiti</div>
                            <div>{{ (int) $workOrder->timeEntries()->sum('deferred_minutes') }} min</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="wo-card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <div class="wo-kicker mb-1">Operatività</div>
                        <h2 class="h5 mb-0">Registra tempo</h2>
                    </div>
                    <span class="wo-chip">Bozza automatica attiva</span>
                </div>

                @if($isClosed)
                    <div class="wo-muted">
                        La registrazione ore e bloccata perche la WorkOrder e chiusa. Se devi correggere un inserimento o completare attivita mancanti, riaprila prima.
                    </div>
                @else
                    @php
                        $defaultStartedAt = str_replace('T', ' ', old('started_at', now()->startOfMinute()->format('Y-m-d H:i')));
                    @endphp

                    <form method="POST" action="{{ route('wo.work-orders.time.store', $workOrder) }}" id="timeEntryForm" data-draft-key="{{ $draftKey }}" data-clear-draft="{{ session('clear_time_draft') ? '1' : '0' }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label wo-form-label">Data e ora inizio</label>
                            <input type="text" name="started_at" class="form-control js-wo-datetime-picker" value="{{ $defaultStartedAt }}" autocomplete="off" required>
                            <div class="form-text">Usa data e orario in formato italiano 24h.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label wo-form-label">Durata (ore)</label>
                            <input type="number" name="duration_hours" class="form-control" value="{{ old('duration_hours') }}" min="0.5" step="0.5" inputmode="decimal" required>
                            <div class="form-text">Inserisci le ore in formato numerico, anche mezze ore, ad esempio 0.5, 1, 1.5, 2.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label wo-form-label">Nota</label>
                            <textarea name="note" class="form-control" rows="4" placeholder="es. installazione, sopralluogo, materiali usati, anomalia rilevata...">{{ old('note') }}</textarea>
                        </div>
                        <div class="wo-actions">
                            <button class="btn btn-primary w-100" type="submit">Salva registrazione</button>
                            <a href="{{ route('wo.work-orders.signature', $workOrder) }}" class="btn btn-outline-dark w-100">Vai alla firma cliente</a>
                        </div>
                        <div class="form-text mt-2">Se passi alla firma o torni indietro, la bozza ore resta memorizzata su questo dispositivo.</div>
                    </form>
                @endif
            </div>
        </div>

        <div class="wo-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <div class="wo-kicker mb-1">Storico personale</div>
                        <h2 class="h5 mb-0">Le mie registrazioni</h2>
                    </div>
                    <span class="wo-chip">{{ $workOrder->timeEntries->count() }} voci</span>
                </div>

                @if($workOrder->timeEntries->count())
                    <div class="table-responsive">
                        <table class="table table-sm wo-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Operatore</th>
                                    <th>Inizio</th>
                                    <th>Fine</th>
                                    <th class="text-end">Min</th>
                                    @if($workOrder->workOrderable instanceof \App\Models\Ticket)
                                        <th class="text-end">Extra</th>
                                        <th class="text-end">Differiti</th>
                                    @endif
                                    <th class="text-end">Azioni</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($workOrder->timeEntries as $e)
                                    <tr>
                                        <td>{{ $e->worker?->name ?: 'Backoffice / import' }}</td>
                                        <td>{{ $e->started_at ? $e->started_at->format('d/m/Y H:i') : '-' }}</td>
                                        <td>{{ $e->ended_at ? $e->ended_at->format('d/m/Y H:i') : '-' }}</td>
                                        <td class="text-end">{{ $e->minutes ?? '-' }}</td>
                                        <!--
                                        @if($workOrder->workOrderable instanceof \App\Models\Ticket)
                                            <td class="text-end">{{ $e->extra_minutes ?? 0 }}</td>
                                            <td class="text-end">{{ $e->deferred_minutes ?? 0 }}</td>
                                        @endif
                                        -->
                                        <td class="text-end">
                                            <div class="d-inline-flex flex-wrap justify-content-end gap-2">
                                                <a href="{{ route('wo.work-orders.time.pdf', [$workOrder, $e]) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
                                                    PDF
                                                </a>
                                                @if($customerEmail !== '')
                                                    <form method="POST" action="{{ route('wo.work-orders.time.send_pdf_email', [$workOrder, $e]) }}" onsubmit="return confirm('Inviare il PDF di questa registrazione al cliente ({{ $customerEmail }}) via email?')">
                                                        @csrf
                                                        <button class="btn btn-outline-primary btn-sm" type="submit">
                                                            Invia email
                                                        </button>
                                                    </form>
                                                @endif
                                                <button class="btn btn-outline-secondary btn-sm" type="button" data-edit-entry="{{ $e->id }}">
                                                    Modifica
                                                </button>
                                                <form method="POST" action="{{ route('wo.work-orders.time.destroy', [$workOrder, $e]) }}" onsubmit="return confirm('Eliminare questa registrazione ore? L\'operazione verra tracciata nel log admin.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-outline-danger btn-sm" type="submit">Elimina</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    @if($e->note)
                                        <tr>
                                            <td colspan="{{ $timeEntryColspan }}" class="text-muted small">{{ $e->note }}</td>
                                        </tr>
                                    @endif
                                    <tr id="edit-entry-{{ $e->id }}" class="{{ $editingEntryId === (int) $e->id ? '' : 'd-none' }}">
                                        <td colspan="{{ $timeEntryColspan }}">
                                            <form method="POST" action="{{ route('wo.work-orders.time.update', [$workOrder, $e]) }}" class="border rounded-3 p-3 bg-light">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="edit_entry_id" value="{{ $e->id }}">
                                                <div class="row g-3">
                                                    <div class="col-md-4">
                                                        <label class="form-label wo-form-label">Data e ora</label>
                                                        <input
                                                            type="text"
                                                            name="started_at"
                                                            class="form-control js-wo-datetime-picker"
                                                            value="{{ $editingEntryId === (int) $e->id ? str_replace('T', ' ', old('started_at', optional($e->started_at)->format('Y-m-d H:i'))) : optional($e->started_at)->format('Y-m-d H:i') }}"
                                                            autocomplete="off"
                                                            required
                                                        >
                                                    </div>
                                                    <div class="col-md-2">
                                                        <label class="form-label wo-form-label">Ore</label>
                                                        <input
                                                            type="number"
                                                            name="duration_hours"
                                                            class="form-control"
                                                            value="{{ $editingEntryId === (int) $e->id ? old('duration_hours', number_format(((int) ($e->minutes ?? 0)) / 60, 2, '.', '')) : number_format(((int) ($e->minutes ?? 0)) / 60, 2, '.', '') }}"
                                                            min="0.5"
                                                            step="0.5"
                                                            inputmode="decimal"
                                                            required
                                                        >
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label wo-form-label">Nota</label>
                                                        <textarea name="note" class="form-control" rows="3">{{ $editingEntryId === (int) $e->id ? old('note', $e->note) : $e->note }}</textarea>
                                                    </div>
                                                    <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                                                        <button class="btn btn-primary btn-sm" type="submit">Salva modifica</button>
                                                        <button class="btn btn-outline-secondary btn-sm" type="button" data-cancel-edit="{{ $e->id }}">Annulla</button>
                                                    </div>
                                                </div>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="wo-muted">Nessuna registrazione.</div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="wo-card mb-3">
            <div class="card-body">
                <div class="wo-kicker mb-1">Avanzamento</div>
                <h2 class="h5 mb-3">{{ $isClosed ? 'WorkOrder bloccata' : 'Aggiorna stato' }}</h2>
                @if($isClosed)
                    <div class="wo-muted mb-3">Lo stato non puo essere modificato finche la WorkOrder resta chiusa.</div>
                    <form method="POST" action="{{ route('wo.work-orders.reopen', $workOrder) }}">
                        @csrf
                        <button class="btn btn-warning w-100" type="submit">Riapri WorkOrder</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('wo.work-orders.status.update', $workOrder) }}">
                        @csrf
                        @method('PATCH')
                        <div class="mb-3">
                            <label class="form-label wo-form-label">Stato</label>
                            <select name="status" class="form-select" required>
                                @foreach($workerStatuses as $code => $label)
                                    <option value="{{ $code }}" {{ old('status', $workOrder->status) === $code ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">L'operaio puo aggiornare lo stato fino alla chiusura. La firma cliente resta un passaggio separato.</div>
                        </div>
                        <button class="btn btn-outline-primary w-100" type="submit">Aggiorna stato</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="wo-card mb-3">
            <div class="card-body">
                <div class="wo-kicker mb-1">Firma</div>
                <h2 class="h5 mb-3">Cliente</h2>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="wo-chip">{{ $workOrder->signature ? 'Firma presente' : 'Da raccogliere' }}</span>
                    @if($workOrder->signature)
                        <span class="wo-chip">{{ $workOrder->signature->signed_by_name }}</span>
                    @endif
                </div>
                @if($signatureUrl)
                    <img src="{{ $signatureUrl }}" alt="Firma" class="img-fluid rounded-4 border mb-3">
                @else
                    <div class="wo-muted mb-3">Nessuna firma presente per questa WorkOrder.</div>
                @endif
                @if($isClosed)
                    <div class="wo-muted">La firma resta visibile ma non modificabile finche la WorkOrder e chiusa.</div>
                @else
                    <a href="{{ route('wo.work-orders.signature', $workOrder) }}" class="btn btn-dark w-100">Apri schermata firma</a>
                @endif
            </div>
        </div>

        <div class="wo-card">
            <div class="card-body">
                <div class="wo-kicker mb-1">Riepilogo rapido</div>
                <h2 class="h5 mb-3">Timeline</h2>
                <div class="d-grid gap-3">
                    <div>
                        <div class="wo-kicker mb-1">Pianificata</div>
                        <div>{{ $workOrder->scheduled_at ? $workOrder->scheduled_at->format('d/m/Y H:i') : 'Non definita' }}</div>
                    </div>
                    <div>
                        <div class="wo-kicker mb-1">Inizio</div>
                        <div>{{ $workOrder->started_at ? $workOrder->started_at->format('d/m/Y H:i') : 'Non iniziata' }}</div>
                    </div>
                    <div>
                        <div class="wo-kicker mb-1">Ultima chiusura</div>
                        <div>{{ $workOrder->closed_at ? $workOrder->closed_at->format('d/m/Y H:i') : 'Non chiusa' }}</div>
                    </div>
                    <div>
                        <div class="wo-kicker mb-1">Chiusa da</div>
                        <div>{{ $workOrder->closedBy?->name ?: $workOrder->closedBy?->email ?: '—' }}</div>
                    </div>
                    <div>
                        <div class="wo-kicker mb-1">Ultima riapertura</div>
                        <div>{{ $workOrder->reopened_at ? $workOrder->reopened_at->format('d/m/Y H:i') : 'Mai riaperta' }}</div>
                    </div>
                    <div>
                        <div class="wo-kicker mb-1">Riaperta da</div>
                        <div>{{ $workOrder->reopenedBy?->name ?: $workOrder->reopenedBy?->email ?: '—' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>
<script>
    (function() {
        if (typeof flatpickr === 'function') {
            document.querySelectorAll('.js-wo-datetime-picker').forEach(function(element) {
                if (element.dataset.flatpickrInitialized === 'true') {
                    return;
                }

                flatpickr(element, {
                    enableTime: true,
                    time_24hr: true,
                    minuteIncrement: 5,
                    altInput: true,
                    altFormat: 'd/m/Y H:i',
                    dateFormat: 'Y-m-d H:i',
                    allowInput: true,
                    locale: 'it',
                    defaultDate: element.value || null,
                });

                element.dataset.flatpickrInitialized = 'true';
            });
        }

        const form = document.getElementById('timeEntryForm');
        if (!form || !window.localStorage) {
            return;
        }

        const key = form.dataset.draftKey;
        const shouldClearDraft = form.dataset.clearDraft === '1';
        const fields = Array.from(form.querySelectorAll('input[name="started_at"], input[name="duration_hours"], textarea[name="note"]'));
        const hasOldInput = {{ ($errors->any() || old('started_at') || old('duration_hours') || old('note')) ? 'true' : 'false' }};

        if (shouldClearDraft) {
            localStorage.removeItem(key);
        }

        if (!hasOldInput) {
            try {
                const savedDraft = JSON.parse(localStorage.getItem(key) || '{}');
                fields.forEach(function(field) {
                    if (typeof savedDraft[field.name] === 'string' && savedDraft[field.name] !== '') {
                        field.value = savedDraft[field.name];
                    }
                });
            } catch (error) {
                localStorage.removeItem(key);
            }
        }

        function persistDraft() {
            const payload = {};
            fields.forEach(function(field) {
                payload[field.name] = field.value;
            });
            localStorage.setItem(key, JSON.stringify(payload));
        }

        fields.forEach(function(field) {
            field.addEventListener('input', persistDraft);
            field.addEventListener('change', persistDraft);
        });

        form.addEventListener('submit', function() {
            persistDraft();
        });

        document.querySelectorAll('[data-edit-entry]').forEach(function(button) {
            button.addEventListener('click', function() {
                const entryId = button.dataset.editEntry;
                document.querySelectorAll('[id^="edit-entry-"]').forEach(function(row) {
                    row.classList.add('d-none');
                });
                const row = document.getElementById('edit-entry-' + entryId);
                if (row) {
                    row.classList.remove('d-none');
                }
            });
        });

        document.querySelectorAll('[data-cancel-edit]').forEach(function(button) {
            button.addEventListener('click', function() {
                const row = document.getElementById('edit-entry-' + button.dataset.cancelEdit);
                if (row) {
                    row.classList.add('d-none');
                }
            });
        });
    })();
</script>
@endpush
