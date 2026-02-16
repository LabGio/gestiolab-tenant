<div class="row g-2">
    <div class="col-12 col-md-3">
        <label class="form-label">Codice</label>
        <input type="text" name="code" value="{{ old('code', $conto?->code ?? '') }}" class="form-control" required>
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

    <div class="col-12">
        <label class="form-label">Parent (opzionale)</label>
        <select name="parent_id" class="form-select">
            <option value="">—</option>
            @foreach($parents as $p)
                <option value="{{ $p->id }}" {{ (string)old('parent_id', $conto?->parent_id ?? '') === (string)$p->id ? 'selected' : '' }}>
                    {{ $p->code }} - {{ $p->name }}
                </option>
            @endforeach
        </select>
        <div class="form-text">Usalo per conti non movimentabili (mastro/sottoconti).</div>
    </div>

    <div class="col-12 col-md-3">
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="is_postable" value="1" id="is_postable"
                {{ old('is_postable', $conto?->is_postable ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_postable">Movimentabile</label>
        </div>
    </div>

    <div class="col-12 col-md-3">
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active"
                {{ old('is_active', $conto?->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Attivo</label>
        </div>
    </div>
</div>
