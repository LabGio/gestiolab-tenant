@php
    $modalId = $modalId ?? 'quoteProductModal';
    $modalLabelId = $modalLabelId ?? ($modalId . 'Label');
    $modalFormId = $modalFormId ?? 'quoteProductModalForm';
    $modalErrorId = $modalErrorId ?? 'quoteProductModalError';
    $modalSaveBtnId = $modalSaveBtnId ?? 'quoteProductModalSaveBtn';
    $modalTitle = $modalTitle ?? 'Nuovo Prodotto';
@endphp

<!-- Product quick-create modal (reused in quotes/orders) -->
<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalLabelId }}" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $modalLabelId }}">{{ $modalTitle }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger d-none" id="{{ $modalErrorId }}" role="alert"></div>

                <form id="{{ $modalFormId }}" autocomplete="off">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Codice Interno *</label>
                            <input type="text" class="form-control" name="sku" required maxlength="255">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Barcode</label>
                            <input type="text" class="form-control" name="barcode" maxlength="255">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">IVA (%)</label>
                            @php($selectedVat = 22.0)
                            <select class="form-select" name="vat_rate">
                                @foreach($vatRates as $rate)
                                    @php($rateValue = (float) $rate)
                                    <option value="{{ $rateValue }}" {{ $rateValue === $selectedVat ? 'selected' : '' }}>{{ rtrim(rtrim(number_format($rateValue, 2, '.', ''), '0'), '.') }}%</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Nome *</label>
                            <input type="text" class="form-control" name="name" required maxlength="255">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Descrizione</label>
                            <textarea class="form-control" name="description" rows="2"></textarea>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Prezzo vendita *</label>
                            <input type="number" step="0.01" class="form-control" name="selling_price" required min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Prezzo costo</label>
                            <input type="number" step="0.01" class="form-control" name="cost_price" min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Giacenza *</label>
                            <input type="number" step="0.001" class="form-control" name="stock" required min="0" value="0">
                        </div>

                        <div class="col-md-12 form-check">
                            <input class="form-check-input" type="checkbox" name="is_active" id="quoteProductIsActive" checked>
                            <label class="form-check-label" for="quoteProductIsActive">Attivo</label>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
                <button type="button" class="btn btn-primary" id="{{ $modalSaveBtnId }}">Crea prodotto</button>
            </div>
        </div>
    </div>
</div>
