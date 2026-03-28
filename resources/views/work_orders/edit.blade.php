@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1>WorkOrder</h1>
            <div class="text-muted">{{ $ownerTypeLabel }} {{ $ownerReference }} — {{ $ownerCustomerName ?: '—' }}</div>
            @if($ownerTitle)
                <div class="text-muted small">{{ $ownerTitle }}</div>
            @endif
        </div>
        <a href="{{ $backUrl }}" class="btn btn-secondary">{{ $backLabel }}</a>
    </div>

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
                                <select name="status" class="form-select" required>
                                    @php
                                        $statuses = [
                                            \App\Models\WorkOrder::STATUS_OPEN => 'Aperta',
                                            \App\Models\WorkOrder::STATUS_IN_PROGRESS => 'In corso',
                                            \App\Models\WorkOrder::STATUS_COMPLETED => 'Completata',
                                            \App\Models\WorkOrder::STATUS_SIGNED => 'Firmata',
                                        ];
                                    @endphp
                                    @foreach($statuses as $code => $label)
                                        <option value="{{ $code }}" {{ old('status', $workOrder->status) === $code ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Team</label>
                                <select name="team_id" class="form-select">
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
                                <select name="worker_ids[]" class="form-select" multiple size="8">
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
                                <textarea name="job_description" class="form-control" rows="3">{{ old('job_description', $workOrder->job_description) }}</textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Note interne</label>
                                <textarea name="internal_notes" class="form-control" rows="3">{{ old('internal_notes', $workOrder->internal_notes) }}</textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Note cliente</label>
                                <textarea name="customer_notes" class="form-control" rows="3">{{ old('customer_notes', $workOrder->customer_notes) }}</textarea>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Pianificata</label>
                                <input type="text" id="scheduled_at" name="scheduled_at" class="form-control" value="{{ old('scheduled_at', $workOrder->scheduled_at ? $workOrder->scheduled_at->format('Y-m-d H:i') : '') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Inizio</label>
                                <input type="text" id="started_at" name="started_at" class="form-control" value="{{ old('started_at', $workOrder->started_at ? $workOrder->started_at->format('Y-m-d H:i') : '') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Fine</label>
                                <input type="text" id="completed_at" name="completed_at" class="form-control" value="{{ old('completed_at', $workOrder->completed_at ? $workOrder->completed_at->format('Y-m-d H:i') : '') }}">
                            </div>
                        </div>

                        <div class="mt-3 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Salva</button>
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
                        <p class="mb-1"><strong>Extra:</strong> {{ (int) $workOrder->timeEntries->sum('extra_minutes') }} min</p>
                        <p class="mb-1"><strong>Differiti:</strong> {{ (int) $workOrder->timeEntries->sum('deferred_minutes') }} min</p>
                    @endif
                    <p class="mb-1"><strong>Firma:</strong> {{ $workOrder->signature ? 'Presente' : 'Non presente' }}</p>
                    @if($workOrder->signature)
                        <p class="mb-0"><strong>Firmato da:</strong> {{ $workOrder->signature->signed_by_name }} ({{ $workOrder->signature->signed_at ? $workOrder->signature->signed_at->format('d/m/Y H:i') : '' }})</p>
                        @php
                            $sigUrl = $workOrder->signature->signature_path ? asset('storage/'.ltrim($workOrder->signature->signature_path,'/')) : null;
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
                    @if($workOrder->timeEntries && $workOrder->timeEntries->count())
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
                                    @foreach($workOrder->timeEntries->sortByDesc('started_at') as $e)
                                        <tr>
                                            <td>{{ optional($e->worker)->name ?: 'Backoffice / import' }}</td>
                                            <td>{{ $e->started_at ? $e->started_at->format('d/m H:i') : '-' }}</td>
                                            <td>{{ $e->ended_at ? $e->ended_at->format('d/m H:i') : '-' }}</td>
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
