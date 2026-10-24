@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuovo Prodotto</h1>
    @php($skuMaxLength = \App\Models\Product::SKU_MAX_LENGTH)
    @php($lastSku = \App\Models\Product::latest('id')->value('sku'))
    @php($skuPattern = '[A-Za-z0-9-]{1,' . $skuMaxLength . '}')
    <form action="{{ route('products.store') }}" method="POST">
        @csrf
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label for="sku" class="form-label">Codice interno @if($lastSku)<small class="text-muted"> (ultimo: {{ $lastSku }})</small>@endif</label>
                <input type="text" class="form-control" id="sku" name="sku" value="{{ old('sku') }}" maxlength="{{ $skuMaxLength }}" pattern="{{ $skuPattern }}" title="Inserisci massimo {{ $skuMaxLength }} caratteri usando lettere, numeri o trattini" required>
            </div>
            <div class="col-md-3">
                <label for="barcode" class="form-label">Barcode (opzionale)</label>
                <input type="text" class="form-control" id="barcode" name="barcode" value="{{ old('barcode') }}">
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label">Nome</label>
                <input type="text" class="form-control" id="name" name="name" required>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12">
                <label for="description" class="form-label">Descrizione</label>
                <textarea class="form-control" id="description" name="description"></textarea>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label for="cost_price" class="form-label">Prezzo di costo</label>
                <input type="number" step="0.01" class="form-control" id="cost_price" name="cost_price">
            </div>
            <div class="col-md-3">
                <label for="selling_price" class="form-label">Prezzo di vendita</label>
                <input type="number" step="0.01" class="form-control" id="selling_price" name="selling_price" required>
            </div>
            <div class="col-md-2">
                <label for="vat_rate" class="form-label">Aliquota IVA (%)</label>
                @php($selectedVat = (float) old('vat_rate', 22))
                <select class="form-select" id="vat_rate" name="vat_rate">
                    @foreach($vatRates as $rate)
                        @php($rateValue = (float) $rate)
                        <option value="{{ $rateValue }}" {{ $selectedVat === $rateValue ? 'selected' : '' }}>{{ rtrim(rtrim(number_format($rateValue, 2, '.', ''), '0'), '.') }}%</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2" id="nature-wrapper" style="display: none;">
                <label for="nature_id" class="form-label">Natura IVA</label>
                <select name="nature_id" id="nature_id" class="form-select">
                    <option value="">-- Seleziona natura --</option>
                    @foreach($natures as $nature)
                        <option value="{{ $nature->id }}" {{ (string) old('nature_id') === (string) $nature->id ? 'selected' : '' }}>{{ $nature->nome }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="stock" class="form-label">Giacenza iniziale</label>
                <input type="number" step="0.001" min="0" class="form-control" id="stock" name="stock" value="{{ old('stock', 0) }}" required>
            </div>
            <div class="col-md-2">
                <label for="minimum_stock" class="form-label">Soglia sottoscorta</label>
                <input type="number" step="0.001" min="0" class="form-control" id="minimum_stock" name="minimum_stock" value="{{ old('minimum_stock', 0) }}">
            </div>
            <div class="col-md-3">
                <input type="hidden" name="tracks_stock" value="0">
                <div class="form-check mt-4">
                    <input type="checkbox" class="form-check-input" id="tracks_stock" name="tracks_stock" value="1" {{ old('tracks_stock') ? 'checked' : '' }}>
                    <label class="form-check-label" for="tracks_stock">Gestisci giacenza e sottoscorta</label>
                </div>
            </div>
        </div>

        <div class="row g-3 align-items-end">
            <div class="col-md-5">
                <label for="category_id" class="form-label">Categoria</label>
                <select name="category_id" id="category_id" class="form-select">
                    <option value="">-- Nessuna --</option>
                    @foreach($categories as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1" {{ old('is_active', 1) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>
            </div>
            <div class="col-md-5 text-md-end">
                <button type="submit" class="btn btn-primary">Salva</button>
                <a href="{{ route('products.index') }}" class="btn btn-secondary">Annulla</a>
            </div>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const vatInput = document.getElementById('vat_rate');
    const natureWrapper = document.getElementById('nature-wrapper');
    const natureSelect = document.getElementById('nature_id');

    const toggleNature = () => {
        const vatValue = parseFloat(vatInput.value || '0');
        const showNature = !Number.isNaN(vatValue) && vatValue === 0;

        natureWrapper.style.display = showNature ? '' : 'none';

        if (!showNature) {
            natureSelect.value = '';
        }
    };

    vatInput.addEventListener('change', toggleNature);
    toggleNature();
});
</script>
@endsection
