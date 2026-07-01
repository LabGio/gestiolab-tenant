@php
    $selectedMastroId = old('mastro_id');
    $selectedContoParentId = old('conto_parent_id');
    $selectedSottocontoCode = old('sottoconto_code');

    if ($conto?->parent?->parent) {
        $selectedMastroId = $selectedMastroId ?? $conto->parent->parent->id;
        $selectedContoParentId = $selectedContoParentId ?? $conto->parent->id;
        $selectedSottocontoCode = $selectedSottocontoCode ?? $conto->sottoconto_code;
    }
@endphp

@if($errors->any())
    <div class="alert alert-danger">
        <div class="fw-semibold mb-1">Controlla i dati inseriti.</div>
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3 js-conto-form" data-children-url-template="{{ $childrenUrlTemplate }}" data-selected-conto-parent-id="{{ $selectedContoParentId }}">
    <div class="col-12 col-md-3">
        <label class="form-label">Mastro</label>
        <select name="mastro_id" id="mastro_id" class="form-select" required>
            <option value="">Seleziona mastro</option>
            @foreach($mastri as $mastro)
                <option value="{{ $mastro->id }}" {{ (string) $selectedMastroId === (string) $mastro->id ? 'selected' : '' }}>
                    {{ $mastro->formatted_code }} - {{ $mastro->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Conto padre</label>
        <select name="conto_parent_id" id="conto_parent_id" class="form-select" required>
            <option value="">Seleziona conto</option>
        </select>
        <div class="form-text">Mostra solo i conti del mastro selezionato.</div>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Sottoconto</label>
        <input
            type="text"
            name="sottoconto_code"
            id="sottoconto_code"
            value="{{ $selectedSottocontoCode ?? '' }}"
            class="form-control"
            inputmode="numeric"
            pattern="\d{5}"
            maxlength="5"
            required
        >
        <div class="form-text">Inserisci 5 cifre numeriche univoche nel conto padre.</div>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Codice completo</label>
        <input type="text" name="code" id="code" value="{{ old('code', $conto?->code ?? '') }}" class="form-control" readonly>
    </div>

    <div class="col-12 col-md-6">
        <label class="form-label">Nome</label>
        <input type="text" name="name" value="{{ old('name', $conto?->name ?? '') }}" class="form-control" required>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Tipo</label>
        @php
            $types = [
                'asset' => 'Attività (asset)',
                'liability' => 'Passività (liability)',
                'equity' => 'Patrimonio netto (equity)',
                'revenue' => 'Ricavi (revenue)',
                'expense' => 'Costi (expense)',
            ];
        @endphp
        <select name="type" class="form-select" required>
            @foreach($types as $k => $label)
                <option value="{{ $k }}" {{ old('type', $conto?->type ?? '') === $k ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Deducibilità %</label>
        <input
            type="number"
            name="deducibilita_percentuale"
            value="{{ old('deducibilita_percentuale', $conto?->deducibilita_percentuale ?? '0.00') }}"
            class="form-control"
            min="0"
            max="100"
            step="0.01"
            required
        >
    </div>

    <div class="col-12">
        <label class="form-label">Descrizione</label>
        <input type="text" name="description" value="{{ old('description', $conto?->description ?? '') }}" class="form-control">
    </div>

    <div class="col-12 col-md-6">
        <label class="form-label">Chiave di sistema</label>
        <select name="system_key" class="form-select">
            <option value="">—</option>
            @foreach($systemKeys as $systemKey)
                <option value="{{ $systemKey }}" {{ old('system_key', $conto?->system_key ?? '') === $systemKey ? 'selected' : '' }}>{{ $systemKey }}</option>
            @endforeach
        </select>
        <div class="form-text">Usala per conti automatici come clienti, fornitori, banca e IVA.</div>
    </div>

    <div class="col-12 col-md-6">
        <label class="form-label">Codice IVA predefinito</label>
        <select name="default_codice_iva_id" class="form-select">
            <option value="">—</option>
            @foreach($codiciIva as $codiceIva)
                <option value="{{ $codiceIva->id }}" {{ (string) old('default_codice_iva_id', $conto?->default_codice_iva_id ?? '') === (string) $codiceIva->id ? 'selected' : '' }}>
                    {{ $codiceIva->code }} — {{ $codiceIva->description }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-12 col-md-3">
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active"
                {{ old('is_active', $conto?->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Attivo</label>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const wrapper = document.querySelector('.js-conto-form');
    if (!wrapper) {
        return;
    }

    const mastroSelect = wrapper.querySelector('#mastro_id');
    const contoSelect = wrapper.querySelector('#conto_parent_id');
    const sottocontoInput = wrapper.querySelector('#sottoconto_code');
    const codeInput = wrapper.querySelector('#code');
    const selectedContoParentId = wrapper.dataset.selectedContoParentId || '';

    function formatContoCode(code) {
        const normalizedCode = String(code || '').replace(/\D/g, '');

        if (normalizedCode.length === 2) {
            return normalizedCode;
        }

        if (normalizedCode.length === 5) {
            return `${normalizedCode.slice(0, 2)}.${String(parseInt(normalizedCode.slice(2), 10)).padStart(2, '0')}`;
        }

        if (normalizedCode.length === 10) {
            return `${normalizedCode.slice(0, 2)}.${String(parseInt(normalizedCode.slice(2, 5), 10)).padStart(2, '0')}.${normalizedCode.slice(5)}`;
        }

        return code || '';
    }

    function updateCode() {
        const selectedOption = contoSelect.options[contoSelect.selectedIndex];
        const contoCode = selectedOption?.dataset.code || '';
        const sottocontoCode = (sottocontoInput.value || '').replace(/\D/g, '').slice(0, 5);

        sottocontoInput.value = sottocontoCode;
        codeInput.value = contoCode && sottocontoCode.length === 5 ? `${contoCode}${sottocontoCode}` : '';
    }

    async function loadConti(mastroId) {
        contoSelect.innerHTML = '<option value="">Seleziona conto</option>';

        if (!mastroId) {
            updateCode();
            return;
        }

        const url = wrapper.dataset.childrenUrlTemplate.replace('/0/children', `/${mastroId}/children`);
        const response = await fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error('Impossibile caricare i conti del mastro selezionato.');
        }

        const payload = await response.json();
        (payload.data || []).forEach(function (conto) {
            const option = document.createElement('option');
            option.value = conto.id;
            option.dataset.code = conto.code;
            option.textContent = `${formatContoCode(conto.code)} - ${conto.name}`;

            if (String(conto.id) === String(selectedContoParentId) || String(conto.id) === String(contoSelect.dataset.pendingValue || '')) {
                option.selected = true;
            }

            contoSelect.appendChild(option);
        });

        updateCode();
    }

    mastroSelect.addEventListener('change', function () {
        contoSelect.dataset.pendingValue = '';
        loadConti(mastroSelect.value).catch(function (error) {
            window.alert(error.message || 'Errore durante il caricamento dei conti.');
        });
    });

    contoSelect.addEventListener('change', updateCode);
    sottocontoInput.addEventListener('input', updateCode);

    if (mastroSelect.value) {
        contoSelect.dataset.pendingValue = selectedContoParentId;
        loadConti(mastroSelect.value).catch(function (error) {
            window.alert(error.message || 'Errore durante il caricamento dei conti.');
        });
    } else {
        updateCode();
    }
});
</script>
@endpush
