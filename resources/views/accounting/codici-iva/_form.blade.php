<div class="row g-3">
    <div class="col-12 col-md-3">
        <label class="form-label">Codice</label>
        <input type="text" name="code" value="{{ old('code', $codiceIva?->code ?? '') }}" class="form-control" required>
    </div>
    <div class="col-12 col-md-6">
        <label class="form-label">Descrizione</label>
        <input type="text" name="description" value="{{ old('description', $codiceIva?->description ?? '') }}" class="form-control" required>
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Aliquota %</label>
        <input type="number" step="0.01" min="0" max="100" name="rate" value="{{ old('rate', $codiceIva?->rate ?? 22) }}" class="form-control" required>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Ambito</label>
        <select name="scope" class="form-select" required>
            @foreach($scopeOptions as $scope => $label)
                <option value="{{ $scope }}" {{ old('scope', $codiceIva?->scope ?? 'sale') === $scope ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Natura</label>
        <input type="text" name="nature" value="{{ old('nature', $codiceIva?->nature ?? '') }}" class="form-control" placeholder="Es. N3.5">
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Regola speciale</label>
        <select name="special_rule" class="form-select" required>
            @foreach($specialRules as $rule => $label)
                <option value="{{ $rule }}" {{ old('special_rule', $codiceIva?->special_rule ?? 'ordinary') === $rule ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Detraibilità %</label>
        <input type="number" step="0.01" min="0" max="100" name="detraibilita_percent" value="{{ old('detraibilita_percent', $codiceIva?->detraibilita_percent ?? 100) }}" class="form-control">
    </div>

    <div class="col-12 col-md-6">
        <label class="form-label">Conto vendite</label>
        <select name="conto_vendite_id" class="form-select">
            <option value="">—</option>
            @foreach($conti as $conto)
                <option value="{{ $conto->id }}" {{ (string) old('conto_vendite_id', $codiceIva?->conto_vendite_id ?? '') === (string) $conto->id ? 'selected' : '' }}>{{ $conto->formatted_code }} — {{ $conto->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-6">
        <label class="form-label">Conto acquisti</label>
        <select name="conto_acquisti_id" class="form-select">
            <option value="">—</option>
            @foreach($conti as $conto)
                <option value="{{ $conto->id }}" {{ (string) old('conto_acquisti_id', $codiceIva?->conto_acquisti_id ?? '') === (string) $conto->id ? 'selected' : '' }}>{{ $conto->formatted_code }} — {{ $conto->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Conto IVA a debito</label>
        <select name="conto_iva_debito_id" class="form-select">
            <option value="">—</option>
            @foreach($conti as $conto)
                <option value="{{ $conto->id }}" {{ (string) old('conto_iva_debito_id', $codiceIva?->conto_iva_debito_id ?? '') === (string) $conto->id ? 'selected' : '' }}>{{ $conto->formatted_code }} — {{ $conto->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-4">
        <label class="form-label">Conto IVA a credito</label>
        <select name="conto_iva_credito_id" class="form-select">
            <option value="">—</option>
            @foreach($conti as $conto)
                <option value="{{ $conto->id }}" {{ (string) old('conto_iva_credito_id', $codiceIva?->conto_iva_credito_id ?? '') === (string) $conto->id ? 'selected' : '' }}>{{ $conto->formatted_code }} — {{ $conto->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-4">
        <label class="form-label">Conto IVA indetraibile</label>
        <select name="conto_indetraibile_id" class="form-select">
            <option value="">—</option>
            @foreach($conti as $conto)
                <option value="{{ $conto->id }}" {{ (string) old('conto_indetraibile_id', $codiceIva?->conto_indetraibile_id ?? '') === (string) $conto->id ? 'selected' : '' }}>{{ $conto->formatted_code }} — {{ $conto->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-12">
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="codiceIvaIsActive" {{ old('is_active', $codiceIva?->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="codiceIvaIsActive">Attivo</label>
        </div>
    </div>
</div>
