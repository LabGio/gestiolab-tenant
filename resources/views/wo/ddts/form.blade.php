@php
    $editing = $ddt->exists;
    $formAction = $editing
        ? route('wo.work-orders.ddts.update', [$workOrder, $ddt])
        : route('wo.work-orders.ddts.store', $workOrder);
    $formItems = old('items');
    if (!is_array($formItems)) {
        $formItems = $editing
            ? $ddt->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'serial_ids' => $item->serials->pluck('id')->all(),
            ])->all()
            : [];
    }
    $catalog = collect($productCatalog)->keyBy('id');
@endphp

<form method="POST" action="{{ $formAction }}" id="workerDdtForm" data-draft-key="wo-ddt-draft-{{ $workOrder->id }}" data-is-create="{{ $editing ? '0' : '1' }}">
    @csrf
    @if($editing) @method('PUT') @endif

    <div class="wo-card mb-3">
        <div class="card-body">
            <div class="wo-kicker mb-1">Destinazione</div>
            <h2 class="h5 mb-3">{{ $customer->company_name }}</h2>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label wo-form-label">Data DDT</label>
                    <input type="date" class="form-control" name="ddt_date" value="{{ old('ddt_date', $ddt->ddt_date ? $ddt->ddt_date->format('Y-m-d') : now()->format('Y-m-d')) }}" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label wo-form-label">Stato</label>
                    <select class="form-select" name="status" required>
                        @foreach(['draft' => 'Bozza', 'confirmed' => 'Confermato', 'sent' => 'Inviato', 'delivered' => 'Consegnato'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $ddt->status ?: 'draft') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label wo-form-label">Indirizzo di spedizione</label>
                    <select class="form-select" name="shipping_address_id">
                        <option value="">Indirizzo cliente predefinito</option>
                        @foreach($shippingAddresses as $address)
                            <option value="{{ $address->address_id }}" @selected((string) old('shipping_address_id', $ddt->shipping_address_id) === (string) $address->address_id)>
                                {{ trim(($address->recipient_name ? $address->recipient_name . ' - ' : '') . $address->street . ' ' . $address->street_number . ', ' . $address->zip_code . ' ' . $address->city) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label wo-form-label">Colli</label>
                    <input type="number" class="form-control" name="packages_count" min="0" inputmode="numeric" value="{{ old('packages_count', $ddt->packages_count) }}">
                </div>
                <div class="col-sm-6">
                    <label class="form-label wo-form-label">Causale</label>
                    <input type="text" class="form-control" name="reason" value="{{ old('reason', $ddt->reason) }}" placeholder="es. vendita o conto visione">
                </div>
                <div class="col-12">
                    <label class="form-label wo-form-label">Note</label>
                    <textarea class="form-control" rows="3" name="notes" placeholder="Note di consegna">{{ old('notes', $ddt->notes) }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="wo-card mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between gap-3 align-items-start mb-3">
                <div>
                    <div class="wo-kicker mb-1">Materiali</div>
                    <h2 class="h5 mb-0">Righe DDT</h2>
                </div>
                <span class="wo-chip" id="ddtTotal">EUR 0,00</span>
            </div>
            <label class="form-label wo-form-label">Cerca prodotto, SKU o barcode</label>
            <div class="d-flex gap-2 mb-3">
                <input type="search" class="form-control" id="productSearch" placeholder="Cerca nel catalogo">
                <button type="button" class="btn btn-outline-primary text-nowrap" id="addProduct">Aggiungi</button>
            </div>
            <select class="form-select mb-3" id="productPicker" size="5" aria-label="Catalogo prodotti">
                @foreach($productCatalog as $product)
                    <option value="{{ $product['id'] }}">{{ $product['name'] }}@if($product['sku']) · {{ $product['sku'] }}@endif</option>
                @endforeach
            </select>
            <div id="itemsList" class="d-grid gap-3"></div>
            <div class="wo-muted small mt-3">Prezzi, IVA e totale sono calcolati dal catalogo e non sono modificabili dal dispositivo.</div>
        </div>
    </div>

    <div class="wo-actions mb-4">
        <a href="{{ route('wo.work-orders.ddts.index', $workOrder) }}" class="btn btn-outline-secondary w-100">Annulla</a>
        <button type="submit" class="btn btn-primary w-100">{{ $editing ? 'Salva DDT' : 'Crea DDT' }}</button>
    </div>
</form>

@push('scripts')
<script>
(() => {
    const catalog = @json($productCatalog);
    const initialItems = @json($formItems);
    const form = document.getElementById('workerDdtForm');
    const list = document.getElementById('itemsList');
    const picker = document.getElementById('productPicker');
    const search = document.getElementById('productSearch');
    const total = document.getElementById('ddtTotal');
    let itemIndex = 0;

    const byId = new Map(catalog.map(product => [String(product.id), product]));
    const format = value => new Intl.NumberFormat('it-IT', {style: 'currency', currency: 'EUR'}).format(value || 0);
    const escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[char]));

    function updateTotals() {
        let value = 0;
        list.querySelectorAll('[data-item-row]').forEach(row => {
            const product = byId.get(row.querySelector('[data-product]').value);
            const quantity = Number(row.querySelector('[data-quantity]').value || 0);
            const subtotal = (Number(product?.selling_price || 0) * quantity);
            row.querySelector('[data-subtotal]').textContent = format(subtotal);
            value += subtotal;
        });
        total.textContent = format(value);
    }

    function renderSerials(row, selected = []) {
        const product = byId.get(row.querySelector('[data-product]').value);
        const serialWrap = row.querySelector('[data-serial-wrap]');
        const serials = product?.serials || [];
        if (!serials.length) {
            serialWrap.innerHTML = '';
            return;
        }
        const name = `items[${row.dataset.index}][serial_ids][]`;
        serialWrap.innerHTML = `<label class="form-label wo-form-label small mb-1">Serial number</label><select class="form-select" multiple name="${name}" data-serials></select>`;
        const select = serialWrap.querySelector('select');
        serials.forEach(serial => {
            const option = new Option(`${serial.serial_number} (${serial.status})`, serial.id, false, selected.map(String).includes(String(serial.id)));
            select.add(option);
        });
    }

    function addItem(item = {}) {
        const productId = String(item.product_id || picker.value || catalog[0]?.id || '');
        if (!byId.has(productId)) return;
        const index = itemIndex++;
        const row = document.createElement('div');
        row.className = 'border rounded-3 p-3';
        row.dataset.itemRow = '1';
        row.dataset.index = index;
        row.innerHTML = `<div class="d-flex justify-content-between gap-2 mb-3"><strong data-product-name></strong><button class="btn btn-outline-danger btn-sm" type="button" data-remove>Rimuovi</button></div><div class="row g-3"><div class="col-12"><select class="form-select" name="items[${index}][product_id]" data-product></select></div><div class="col-6"><label class="form-label wo-form-label">Quantità</label><input class="form-control" type="number" inputmode="decimal" step="0.001" min="0.001" name="items[${index}][quantity]" data-quantity required></div><div class="col-6"><label class="form-label wo-form-label">Totale riga</label><div class="form-control bg-light" data-subtotal></div></div><div class="col-12" data-serial-wrap></div></div>`;
        const select = row.querySelector('[data-product]');
        catalog.forEach(product => select.add(new Option(`${product.name}${product.sku ? ' · ' + product.sku : ''}`, product.id, false, String(product.id) === productId)));
        row.querySelector('[data-quantity]').value = item.quantity || 1;
        row.querySelector('[data-product-name]').textContent = byId.get(productId).name;
        select.addEventListener('change', () => {
            row.querySelector('[data-product-name]').textContent = byId.get(select.value).name;
            renderSerials(row);
            updateTotals();
            saveDraft();
        });
        row.querySelector('[data-quantity]').addEventListener('input', () => { updateTotals(); saveDraft(); });
        row.querySelector('[data-remove]').addEventListener('click', () => { row.remove(); updateTotals(); saveDraft(); });
        list.append(row);
        renderSerials(row, item.serial_ids || []);
        updateTotals();
    }

    function saveDraft() {
        if (form.dataset.isCreate !== '1' || !window.localStorage) return;
        const fields = ['ddt_date', 'status', 'shipping_address_id', 'packages_count', 'reason', 'notes'];
        const payload = {fields: {}, items: []};
        fields.forEach(name => {
            const field = form.querySelector(`[name="${name}"]`);
            payload.fields[name] = field?.value || '';
        });
        list.querySelectorAll('[data-item-row]').forEach(row => payload.items.push({
            product_id: row.querySelector('[data-product]').value,
            quantity: row.querySelector('[data-quantity]').value,
            serial_ids: Array.from(row.querySelectorAll('[data-serials] option:checked')).map(option => option.value),
        }));
        localStorage.setItem(form.dataset.draftKey, JSON.stringify(payload));
    }

    function restoreDraft() {
        if (form.dataset.isCreate !== '1' || initialItems.length || !window.localStorage) return;
        try {
            const draft = JSON.parse(localStorage.getItem(form.dataset.draftKey) || 'null');
            if (!draft) return;
            Object.entries(draft.fields || {}).forEach(([name, value]) => {
                const field = form.querySelector(`[name="${name}"]`);
                if (field && value !== '') field.value = value;
            });
            (draft.items || []).forEach(addItem);
        } catch (error) {
            localStorage.removeItem(form.dataset.draftKey);
        }
    }

    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        Array.from(picker.options).forEach(option => {
            option.hidden = query !== '' && !option.text.toLocaleLowerCase().includes(query);
        });
    });
    document.getElementById('addProduct').addEventListener('click', () => addItem());
    form.addEventListener('input', saveDraft);
    form.addEventListener('change', saveDraft);
    form.addEventListener('submit', () => {
        if (form.dataset.isCreate === '1' && window.localStorage) localStorage.removeItem(form.dataset.draftKey);
    });
    restoreDraft();
    initialItems.forEach(addItem);
})();
</script>
@endpush
