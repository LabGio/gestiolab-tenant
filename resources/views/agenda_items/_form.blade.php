@php
    $selectedReminders = collect(old('reminder_offsets', $agendaItem->relationLoaded('reminders') ? $agendaItem->reminder_offsets : []))
        ->map(fn ($value) => (string) $value)
        ->all();
    $selectedScope = old('visibility_scope', $agendaItem->visibility_scope);
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="subject_id" class="form-label">Cliente censito</label>
        <select name="subject_id" id="subject_id" class="form-select @error('subject_id') is-invalid @enderror" data-agenda-customer-select>
            <option value="">Nessuno</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected((string) old('subject_id', $agendaItem->subject_id) === (string) $customer->id)>{{ $customer->company_name }}</option>
            @endforeach
        </select>
        <div class="form-text">Puoi cercare il cliente digitando ragione sociale.</div>
        @error('subject_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="customer_name" class="form-label">Cliente libero</label>
        <input type="text" name="customer_name" id="customer_name" class="form-control @error('customer_name') is-invalid @enderror" value="{{ old('customer_name', $agendaItem->customer_name) }}" placeholder="Inserisci nome cliente se non presente in anagrafica">
        @error('customer_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-8">
        <label for="reason" class="form-label">Motivo</label>
        <input type="text" name="reason" id="reason" class="form-control @error('reason') is-invalid @enderror" value="{{ old('reason', $agendaItem->reason) }}" required>
        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4">
        <label for="status" class="form-label">Stato</label>
        <select name="status" id="status" class="form-select @error('status') is-invalid @enderror" required>
            @foreach($statusLabels as $status => $label)
                <option value="{{ $status }}" @selected(old('status', $agendaItem->status) === $status)>{{ $label }}</option>
            @endforeach
        </select>
        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="scheduled_at" class="form-label">Data e ora impegno</label>
        <input type="datetime-local" name="scheduled_at" id="scheduled_at" class="form-control @error('scheduled_at') is-invalid @enderror" value="{{ old('scheduled_at', optional($agendaItem->scheduled_at)->format('Y-m-d\TH:i')) }}" required>
        @error('scheduled_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="due_at" class="form-label">Scadenza</label>
        <input type="datetime-local" name="due_at" id="due_at" class="form-control @error('due_at') is-invalid @enderror" value="{{ old('due_at', optional($agendaItem->due_at)->format('Y-m-d\TH:i')) }}">
        @error('due_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="visibility_scope" class="form-label">Chi lo vede</label>
        <select name="visibility_scope" id="visibility_scope" class="form-select @error('visibility_scope') is-invalid @enderror" data-agenda-scope required>
            @foreach($visibilityLabels as $scope => $label)
                <option value="{{ $scope }}" @selected($selectedScope === $scope)>{{ $label }}</option>
            @endforeach
        </select>
        <div class="form-text">Se scegli un profilo specifico, usa il campo sotto per indicare esattamente quale agente o operaio puo vederlo.</div>
        @error('visibility_scope')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    @isset($agents)
        <div class="col-md-6" data-agenda-agent-wrap>
            <label for="assigned_agent_id" class="form-label">Agente specifico</label>
            <select name="assigned_agent_id" id="assigned_agent_id" class="form-select @error('assigned_agent_id') is-invalid @enderror" data-agenda-agent-select>
                <option value="">Seleziona agente</option>
                @foreach($agents as $agent)
                    <option value="{{ $agent->id }}" @selected((string) old('assigned_agent_id', $agendaItem->assigned_agent_id) === (string) $agent->id)>{{ $agent->name }}</option>
                @endforeach
            </select>
            <div class="form-text">Seleziona il singolo agente che puo vedere e gestire l'impegno.</div>
            @error('assigned_agent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endisset

    @isset($workers)
        <div class="col-md-6" data-agenda-worker-wrap>
            <label for="assigned_worker_id" class="form-label">Operaio specifico</label>
            <select name="assigned_worker_id" id="assigned_worker_id" class="form-select @error('assigned_worker_id') is-invalid @enderror" data-agenda-worker-select>
                <option value="">Seleziona operaio</option>
                @foreach($workers as $worker)
                    <option value="{{ $worker->id }}" @selected((string) old('assigned_worker_id', $agendaItem->assigned_worker_id) === (string) $worker->id)>{{ $worker->name }}</option>
                @endforeach
            </select>
            <div class="form-text">Seleziona il singolo operaio che puo vedere e gestire l'impegno.</div>
            @error('assigned_worker_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endisset

    <div class="col-12">
        <label for="notes" class="form-label">Note</label>
        <textarea name="notes" id="notes" rows="4" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $agendaItem->notes) }}</textarea>
        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" value="1" id="send_login_alert" name="send_login_alert" @checked(old('send_login_alert', $agendaItem->send_login_alert))>
            <label class="form-check-label" for="send_login_alert">Mostra alert dopo login</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" value="1" id="send_email" name="send_email" @checked(old('send_email', $agendaItem->send_email))>
            <label class="form-check-label" for="send_email">Invia reminder via mail</label>
        </div>
    </div>

    <div class="col-md-6">
        <label class="form-label d-block">Reminder</label>
        <div class="d-flex flex-wrap gap-2">
            @foreach($reminderPresets as $offset => $label)
                <div class="form-check form-check-inline me-0">
                    <input class="btn-check" type="checkbox" name="reminder_offsets[]" id="reminder_{{ $offset }}" value="{{ $offset }}" @checked(in_array((string) $offset, $selectedReminders, true))>
                    <label class="btn btn-outline-secondary btn-sm" for="reminder_{{ $offset }}">{{ $label }}</label>
                </div>
            @endforeach
        </div>
        @error('reminder_offsets')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        @error('reminder_offsets.*')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>
</div>

@push('scripts')
<script>
    (() => {
        const scopeSelect = document.querySelector('[data-agenda-scope]');
        if (!scopeSelect) {
            return;
        }

        const agentWrap = document.querySelector('[data-agenda-agent-wrap]');
        const workerWrap = document.querySelector('[data-agenda-worker-wrap]');

        const toggleSpecificFields = () => {
            const scope = scopeSelect.value;

            if (agentWrap) {
                agentWrap.style.display = scope === 'admin_agent' ? '' : 'none';
            }

            if (workerWrap) {
                workerWrap.style.display = scope === 'admin_worker' ? '' : 'none';
            }
        };

        scopeSelect.addEventListener('change', toggleSpecificFields);
        toggleSpecificFields();

        const initSearchableSelect = (selector, placeholder) => {
            const element = document.querySelector(selector);
            if (!element || typeof TomSelect !== 'function' || element.tomselect) {
                return;
            }

            new TomSelect(element, {
                create: false,
                allowEmptyOption: true,
                maxOptions: 1000,
                placeholder,
            });
        };

        initSearchableSelect('[data-agenda-customer-select]', 'Cerca cliente...');
        initSearchableSelect('[data-agenda-agent-select]', 'Cerca agente...');
        initSearchableSelect('[data-agenda-worker-select]', 'Cerca operaio...');
    })();
</script>
@endpush
