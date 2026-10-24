@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Prodotto</h1>
    @php($skuMaxLength = \App\Models\Product::SKU_MAX_LENGTH)
    @php($skuPattern = '[A-Za-z0-9-]{1,' . $skuMaxLength . '}')

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('products.update', $product) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label for="sku" class="form-label">Codice interno</label>
                <input type="text" class="form-control" id="sku" name="sku" value="{{ old('sku', $product->sku) }}" maxlength="{{ $skuMaxLength }}" pattern="{{ $skuPattern }}" title="Inserisci massimo {{ $skuMaxLength }} caratteri usando lettere, numeri o trattini" required>
            </div>
            <div class="col-md-3">
                <label for="barcode" class="form-label">Barcode</label>
                <input type="text" class="form-control" id="barcode" name="barcode" value="{{ $product->barcode }}">
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label">Nome</label>
                <input type="text" class="form-control" id="name" name="name" value="{{ $product->name }}" required>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12">
                <label for="description" class="form-label">Descrizione</label>
                <textarea class="form-control" id="description" name="description">{{ $product->description }}</textarea>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label for="cost_price" class="form-label">Prezzo di costo</label>
                <input type="number" step="0.01" class="form-control" id="cost_price" name="cost_price" value="{{ $product->cost_price }}">
            </div>
            <div class="col-md-3">
                <label for="selling_price" class="form-label">Prezzo di vendita</label>
                <input type="number" step="0.01" class="form-control" id="selling_price" name="selling_price" value="{{ $product->selling_price }}" required>
            </div>
            <div class="col-md-2">
                <label for="vat_rate" class="form-label">Aliquota IVA (%)</label>
                @php($selectedVat = (float) old('vat_rate', $product->vat_rate))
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
                        <option value="{{ $nature->id }}" {{ (string) old('nature_id', $product->nature_id) === (string) $nature->id ? 'selected' : '' }}>{{ $nature->nome }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="minimum_stock" class="form-label">Soglia sottoscorta</label>
                <input type="number" step="0.001" min="0" class="form-control" id="minimum_stock" name="minimum_stock" value="{{ old('minimum_stock', $product->minimum_stock) }}">
            </div>
            <div class="col-md-3">
                <input type="hidden" name="tracks_stock" value="0">
                <div class="form-check mt-4">
                    <input type="checkbox" class="form-check-input" id="tracks_stock" name="tracks_stock" value="1" {{ old('tracks_stock', $product->tracks_stock) ? 'checked' : '' }}>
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
                        <option value="{{ $id }}" {{ $product->category_id == $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1" {{ old('is_active', $product->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>
            </div>
            <div class="col-md-5 text-md-end">
                <button type="submit" class="btn btn-primary">Aggiorna</button>
                <a href="{{ route('products.index') }}" class="btn btn-secondary">Annulla</a>
            </div>
        </div>
    </form>

    <div class="card mt-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Serial number</strong>
            <span class="text-muted">Totale: {{ $product->serials->count() }}</span>
        </div>
        <div class="card-body">
            @php($statuses = ['available' => 'Disponibile', 'sold' => 'Venduto', 'reserved' => 'Riservato', 'returned' => 'Reso', 'defective' => 'Difettoso'])

            <form action="{{ route('products.serials.store', $product) }}" method="POST" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-4">
                    <label for="serial_status" class="form-label mb-0">Stato</label>
                    <select class="form-select" id="serial_status" name="status">
                        @foreach($statuses as $key => $label)
                            <option value="{{ $key }}" {{ old('status', 'available') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label for="serial_numbers" class="form-label mb-0">Serial number (uno per riga)</label>
                    <textarea name="serial_numbers" id="serial_numbers" class="form-control" rows="3" placeholder="SN001&#10;SN002&#10;SN003" required>{{ old('serial_numbers') }}</textarea>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary">Aggiungi</button>
                </div>
                <div class="col-12">
                    <label for="serial_notes" class="form-label mb-0">Note (opzionali)</label>
                    <input type="text" class="form-control" id="serial_notes" name="notes" value="{{ old('notes') }}" placeholder="es. lotto/packing list">
                </div>
            </form>

            <div class="table-responsive mt-3">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th style="width: 220px;">Serial</th>
                            <th style="width: 180px;">Stato</th>
                            <th style="width: 220px;">Origine</th>
                            <th>Note</th>
                            <th style="width: 170px; text-align: right;">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($product->serials as $serial)
                            <tr>
                                <td>{{ $serial->serial_number }}</td>
                                <td>
                                    <select name="status" class="form-select form-select-sm" form="serial-form-{{ $serial->id }}">
                                        @foreach($statuses as $key => $label)
                                            <option value="{{ $key }}" {{ $serial->status === $key ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    @if($serial->invoice_id)
                                        <a href="{{ route('invoices.show', $serial->invoice_id) }}" class="text-decoration-none">Fattura #{{ $serial->invoice_id }}</a>
                                    @elseif($serial->received_invoice_id)
                                        <a href="{{ route('passive-invoices.show', $serial->received_invoice_id) }}" class="text-decoration-none">Passiva #{{ $serial->received_invoice_id }}</a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="text" name="notes" class="form-control form-control-sm" form="serial-form-{{ $serial->id }}" value="{{ $serial->notes }}" placeholder="Note...">
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <form id="serial-form-{{ $serial->id }}" action="{{ route('products.serials.update', [$product, $serial]) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="serial_number" value="{{ $serial->serial_number }}">
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Salva</button>
                                    </form>
                                    <form action="{{ route('products.serials.destroy', [$product, $serial]) }}" method="POST" class="d-inline" onsubmit="return confirm('Eliminare questo serial number?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-muted">Nessun serial number registrato per questo prodotto.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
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
