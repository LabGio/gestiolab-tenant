(function() {
    const DATA = window.DDT_DATA || {};
    const ddtNumbering = DATA.ddtNumbering || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productCatalog = Array.isArray(DATA.productCatalog) ? DATA.productCatalog : [];
    const processingTypes = Array.isArray(DATA.processingTypes) ? DATA.processingTypes : [];
    const thirdPartyEnabled = !!DATA.thirdPartyEnabled;
    const VAT_RATE_OPTIONS = Array.isArray(DATA.vatRates) && DATA.vatRates.length
        ? DATA.vatRates.map((rate) => {
            const numeric = parseFloat(rate);
            return Number.isNaN(numeric) ? null : String(numeric).replace(/\.0+$/, '');
        }).filter((rate) => rate !== null)
        : ['0', '4', '5', '10', '22'];

    function normalizeVatRateValue(value) {
        const numeric = parseFloat(value);
        if (Number.isNaN(numeric)) return '22';
        const normalized = String(numeric).replace(/\.0+$/, '');
        return VAT_RATE_OPTIONS.includes(normalized) ? normalized : '22';
    }

    function renderVatRateOptions(selectedValue) {
        const selected = normalizeVatRateValue(selectedValue);
        return VAT_RATE_OPTIONS
            .map((rate) => `<option value="${rate}"${rate === selected ? ' selected' : ''}>${rate}%</option>`)
            .join('');
    }

    // UX: if a product is selected twice, merge by incrementing quantity on the existing row
    // and moving focus there (instead of allowing duplicates).
    const MERGE_DUPLICATE_PRODUCTS = true;
    let suppressProductSelectChange = false;

    let toastHideTimeoutId = null;
    let toastInstance = null;

    function cssEscape(value) {
        const v = value != null ? String(value) : '';
        if (typeof CSS !== 'undefined' && CSS && typeof CSS.escape === 'function') return CSS.escape(v);
        return v.replace(/[^a-zA-Z0-9_-]/g, '\\$&');
    }

    function ensureActionToastEls() {
        const toastId = 'ddtMergeToast';
        const containerId = 'ddtToastContainer';

        let container = document.getElementById(containerId);
        if (!container) {
            container = document.createElement('div');
            container.id = containerId;
            container.className = 'position-fixed bottom-0 end-0 p-3';
            container.style.zIndex = '1080';
            (document.body || document.documentElement).appendChild(container);
        }

        let toastEl = document.getElementById(toastId);
        if (!toastEl) {
            toastEl = document.createElement('div');
            toastEl.id = toastId;
            toastEl.className = 'toast align-items-center text-bg-info border-0';
            toastEl.setAttribute('role', 'status');
            toastEl.setAttribute('aria-live', 'polite');
            toastEl.setAttribute('aria-atomic', 'true');
            toastEl.setAttribute('data-bs-delay', '3500');
            toastEl.innerHTML = `
                <div class="d-flex">
                    <div class="toast-body" id="${toastId}Body"></div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" aria-label="Close"></button>
                </div>
            `;
            container.appendChild(toastEl);

            const closeBtn = toastEl.querySelector('button.btn-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', () => {
                    if (toastInstance && typeof toastInstance.hide === 'function') {
                        toastInstance.hide();
                    } else {
                        toastEl.classList.remove('show');
                    }
                });
            }
        }

        const bodyEl = document.getElementById(`${toastId}Body`) || toastEl.querySelector('.toast-body');
        return { toastEl, bodyEl };
    }

    function getSelectedProductNameFromTopRow(topRow, productId) {
        const pid = productId != null ? String(productId) : '';
        if (!topRow || !pid) return '';

        const selectEl = topRow.querySelector('select[name*="[product_id]"]');
        if (!selectEl) return '';

        const opt = selectEl.querySelector(`option[value="${cssEscape(pid)}"]`);
        if (opt && opt.dataset && opt.dataset.name) return String(opt.dataset.name);
        if (opt && opt.textContent) return String(opt.textContent).split('—')[0].trim();
        return '';
    }

    function highlightMergedRows(topRow) {
        if (!topRow) return;
        const bottomRow = getBottomRowForTopRow(topRow);

        topRow.classList.add('table-warning');
        if (bottomRow) bottomRow.classList.add('table-warning');

        setTimeout(() => {
            topRow.classList.remove('table-warning');
            if (bottomRow) bottomRow.classList.remove('table-warning');
        }, 2000);
    }

    function showActionToast(message) {
        if (!message) return;
        const { toastEl, bodyEl } = ensureActionToastEls();
        if (bodyEl) bodyEl.textContent = message;

        if (window.bootstrap && window.bootstrap.Toast) {
            toastInstance = toastInstance || window.bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3500, autohide: true });
            toastInstance.show();
        } else {
            toastEl.classList.add('show');
            if (toastHideTimeoutId) clearTimeout(toastHideTimeoutId);
            toastHideTimeoutId = setTimeout(() => {
                toastEl.classList.remove('show');
            }, 3500);
        }
    }

    const productIndex = {
        byId: Object.create(null),
    };

    function normalizeSerialEntry(serial) {
        if (!serial) return null;
        if (typeof serial === 'string') {
            return {
                id: '',
                serial_number: serial,
                status: 'available',
                invoice_id: null,
                invoice_item_id: null,
            };
        }

        const serialNumber = serial.serial_number != null ? String(serial.serial_number) : '';
        if (!serialNumber) return null;

        return {
            id: serial.id != null ? String(serial.id) : '',
            serial_number: serialNumber,
            status: serial.status != null ? String(serial.status) : 'available',
            invoice_id: serial.invoice_id != null ? String(serial.invoice_id) : null,
            invoice_item_id: serial.invoice_item_id != null ? String(serial.invoice_item_id) : null,
        };
    }

    function normalizeProductSerials(product) {
        if (!product) return [];
        const serials = Array.isArray(product.serials) ? product.serials : [];
        return serials.map(normalizeSerialEntry).filter(Boolean);
    }

    function rebuildProductIndex() {
        productIndex.byId = Object.create(null);
        productCatalog.forEach(p => {
            if (!p || p.id == null) return;
            p.serials = normalizeProductSerials(p);
            productIndex.byId[String(p.id)] = p;
        });
    }

    rebuildProductIndex();

    // Customer -> Shipping address select
    let preferredShippingAddressId = (DATA.selectedShippingAddressId != null ? String(DATA.selectedShippingAddressId) : '').trim();

    function setShippingAddressSelectState(selectEl, { disabled, message } = {}) {
        if (!selectEl) return;
        if (typeof disabled === 'boolean') selectEl.disabled = disabled;
        if (message != null) {
            selectEl.innerHTML = '';
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = String(message);
            selectEl.appendChild(opt);
        }
    }

    function buildShippingAddressOptions(selectEl, addresses) {
        if (!selectEl) return;
        selectEl.innerHTML = '';

        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = '-- Seleziona indirizzo di spedizione --';
        selectEl.appendChild(ph);

        (addresses || []).forEach(a => {
            if (!a || a.id == null) return;
            const opt = document.createElement('option');
            opt.value = String(a.id);
            opt.textContent = a.label ? String(a.label) : ('Indirizzo #' + String(a.id));
            if (a.is_default) opt.textContent += ' (predefinito)';
            selectEl.appendChild(opt);
        });
    }

    async function loadShippingAddressesForCustomerName(customerName) {
        const url = DATA.customerShippingAddressesUrl;
        if (!url) return { addresses: [] };

        const u = new URL(String(url), window.location.origin);
        u.searchParams.set('customer_name', customerName || '');

        const res = await fetch(u.toString(), {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        const payload = await res.json().catch(() => null);
        if (!res.ok) {
            const msg = payload && payload.message ? payload.message : 'Errore durante il caricamento degli indirizzi.';
            throw new Error(msg);
        }
        return payload || { addresses: [] };
    }

    async function refreshShippingAddressSelect() {
        const customerEl = document.getElementById('customer_name');
        const shipEl = document.getElementById('shipping_address_id');
        if (!shipEl) return;

        const customerName = customerEl ? String(customerEl.value || '').trim() : '';
        if (!customerName) {
            setShippingAddressSelectState(shipEl, { disabled: true, message: '-- Seleziona prima un cliente --' });
            return;
        }

        setShippingAddressSelectState(shipEl, { disabled: true, message: 'Caricamento indirizzi...' });

        try {
            const payload = await loadShippingAddressesForCustomerName(customerName);
            const addresses = (payload && Array.isArray(payload.addresses)) ? payload.addresses : [];

            if (!addresses.length) {
                setShippingAddressSelectState(shipEl, { disabled: true, message: 'Nessun indirizzo di spedizione per questo cliente.' });
                return;
            }

            buildShippingAddressOptions(shipEl, addresses);
            shipEl.disabled = false;

            // Prefer old/edit selection, otherwise default
            const preferred = (preferredShippingAddressId || '').trim();
            if (preferred && shipEl.querySelector(`option[value="${cssEscape(preferred)}"]`)) {
                shipEl.value = preferred;
                return;
            }

            const def = addresses.find(a => a && a.is_default);
            if (def && def.id != null) {
                shipEl.value = String(def.id);
            }
        } catch (err) {
            setShippingAddressSelectState(shipEl, { disabled: true, message: 'Errore caricamento indirizzi.' });
            // keep it quiet: DDT form has no global error box, use toast
            showActionToast(err && err.message ? err.message : 'Errore caricamento indirizzi.');
        }
    }

    function optionLabelForProduct(p) {
        if (!p) return '';
        const parts = [];
        if (p.name) parts.push(String(p.name));
        if (p.sku) parts.push(String(p.sku));
        if (p.barcode) parts.push(String(p.barcode));
        return parts.join(' — ');
    }

    function displayNameForProduct(p) {
        if (!p) return '';
        return p.name != null ? String(p.name) : '';
    }

    function buildProductOptionsHtml(selectedId = '') {
        const selectedKey = selectedId != null ? String(selectedId) : '';
        const opts = ['<option value="">Cerca Prodotto</option>'];
        productCatalog.forEach(p => {
            if (!p || p.id == null) return;
            const id = String(p.id);
            const label = optionLabelForProduct(p).replace(/"/g, '&quot;');
            const name = displayNameForProduct(p).replace(/"/g, '&quot;');
            opts.push(`<option value="${id}" data-name="${name}" ${id === selectedKey ? 'selected' : ''}>${label}</option>`);
        });
        return opts.join('');
    }

    function initProductSelect(selectEl) {
        if (!selectEl || selectEl.dataset.tsInitialized === '1') return;
        if (typeof TomSelect === 'undefined') return;

        const ts = new TomSelect(selectEl, {
            create: false,
            allowEmptyOption: true,
            maxOptions: 2000,
            placeholder: 'Cerca Prodotto',
            render: {
                option: function(data, escape) {
                    return '<div>' + escape(data.text || '') + '</div>';
                },
                item: function(data, escape) {
                    const name = data.name || data.text || '';
                    return '<div>' + escape(name) + '</div>';
                }
            }
        });
        selectEl.dataset.tsInitialized = '1';
        selectEl._tom = ts;
        selectEl.dataset.prevValue = (selectEl.value ?? '').toString();

        selectEl.addEventListener('focus', () => {
            window.DDT_UI = window.DDT_UI || {};
            window.DDT_UI.lastProductSelectEl = selectEl;
            selectEl.dataset.prevValue = (selectEl.value ?? '').toString();
        });
    }

    function getBottomRowForTopRow(topRow) {
        if (!topRow) return null;
        const index = topRow.getAttribute('data-item-index');
        const next = topRow.nextElementSibling;
        if (next && next.matches(`tr.ddt-item-row-bottom[data-item-index="${index}"]`)) return next;
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return null;
        return tbody.querySelector(`tr.ddt-item-row-bottom[data-item-index="${index}"]`);
    }

    function computeNextIndexFromDom() {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return itemIndex;
        const rows = tbody.querySelectorAll('tr[data-item-index]');
        let maxIdx = -1;
        rows.forEach((tr) => {
            const idx = parseInt(tr.getAttribute('data-item-index'), 10);
            if (!Number.isNaN(idx)) maxIdx = Math.max(maxIdx, idx);
        });
        return Math.max(itemIndex, maxIdx + 1);
    }

    function createTopRow(index, productName = '', sku = '', description = '') {
        const row = document.createElement('tr');
        row.className = 'ddt-item-row-top border-bottom-0';
        row.setAttribute('data-item-index', String(index));
        row.style.borderTop = '4px solid var(--bs-secondary)';
        row.innerHTML = `
            <td>
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label mb-1">Prodotto</label>
                        <select class="form-control ddt-product-select" name="items[${index}][product_id]" required>
                            ${buildProductOptionsHtml(productName)}
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">Codice Interno</label>
                        <input type="text" class="form-control" name="items[${index}][sku]" value="${sku}">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label mb-1">Descrizione</label>
                        <input type="text" class="form-control" name="items[${index}][description]" value="${description}">
                    </div>
                </div>
            </td>
            <td>
                <button type="button" class="btn btn-danger btn-sm" onclick="window.removeDdtItemRows && window.removeDdtItemRows(this);">Rimuovi</button>
            </td>
        `;
        return row;
    }

    function createBottomRow(index, barcode = '', quantity = '', price = '', vat_rate = '', subtotal = '') {
        const processingColumnHtml = thirdPartyEnabled
            ? `
                    <div class="col-md-2">
                        <label class="form-label mb-1">Lavorazione</label>
                        <select class="form-control" name="items[${index}][processing_type_id]">
                            <option value="">Generica</option>
                            ${processingTypes.map((t) => `<option value="${t.id}">${(t.name || '').replace(/</g, '&lt;').replace(/>/g, '&gt;')}</option>`).join('')}
                        </select>
                        <input type="hidden" name="items[${index}][processing_type]" value="">
                        <input type="hidden" name="items[${index}][third_party_price_list_id]" value="">
                        <input type="hidden" name="items[${index}][price_manually_overridden]" value="0">
                    </div>
              `
            : '';
        const subtotalColClass = thirdPartyEnabled ? 'col-md-1' : 'col-md-2';

        const row = document.createElement('tr');
        row.className = 'ddt-item-row-bottom table-light border-top-0';
        row.setAttribute('data-item-index', String(index));
        row.style.borderBottom = '4px solid var(--bs-secondary)';
        row.innerHTML = `
            <td colspan="2">
                <div class="row g-2">
                    <div class="col-md-2">
                        <label class="form-label mb-1">Barcode</label>
                        <input type="text" class="form-control" name="items[${index}][barcode]" value="${barcode}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">Prezzo</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][price]" value="${price}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">Quantità</label>
                        <input type="number" step="0.001" min="0.001" class="form-control" name="items[${index}][quantity]" value="${quantity}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">IVA (%)</label>
                        <select class="form-select" name="items[${index}][vat_rate]">
                            ${renderVatRateOptions(vat_rate)}
                        </select>
                    </div>
                    ${processingColumnHtml}
                    <div class="${subtotalColClass}">
                        <label class="form-label mb-1">Subtotale</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][subtotal]" value="${subtotal}" required readonly>
                    </div>
                    <div class="${subtotalColClass}">
                        <label class="form-label mb-1">Subtotale (con IVA)</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][subtotal_with_vat]" value="" readonly>
                    </div>
                </div>
                <div class="row g-2 mt-1 serial-row" data-item-index="${index}" style="display:none;">
                    <div class="col-12" data-serial-wrapper>
                        <label class="form-label mb-1">Serial number</label>
                        <select class="form-select ddt-serial-select" name="items[${index}][serial_ids][]" multiple size="4"></select>
                        <div class="form-text serial-help-text">Per articoli serializzati seleziona un seriale per ogni pezzo spedito.</div>
                    </div>
                </div>
            </td>
        `;
        return row;
    }

    function addItemRow(productId = '', quantity = 1, price = 0, vat_rate = '22.00', subtotal = 0, sku = '', barcode = '', description = '') {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return;

        itemIndex = computeNextIndexFromDom();
        const topRow = createTopRow(itemIndex, productId, sku, description);
        const bottomRow = createBottomRow(itemIndex, barcode, quantity, price, vat_rate, subtotal);

        // Inserisci in alto (come Quote/Ordini)
        if (tbody.firstChild) {
            tbody.insertBefore(bottomRow, tbody.firstChild);
            tbody.insertBefore(topRow, bottomRow);
        } else {
            tbody.appendChild(topRow);
            tbody.appendChild(bottomRow);
        }

        itemIndex++;

        // Init TomSelect for the newly inserted row
        const productSelect = topRow.querySelector('select.ddt-product-select');
        if (productSelect) {
            initProductSelect(productSelect);
            if (productSelect.value) {
                productSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        updateRowSubtotals(bottomRow);
        updateDdtTotal();
    }

    function updateDdtTotal() {
        const subtotals = document.querySelectorAll('input[name*="[subtotal]"]');
        const subtotalsWithVat = document.querySelectorAll('input[name*="[subtotal_with_vat]"]');
        let total = 0;
        let totalWithVat = 0;
        subtotals.forEach(sub => {
            total += parseFloat(sub.value) || 0;
        });
        subtotalsWithVat.forEach(sub => {
            totalWithVat += parseFloat(sub.value) || 0;
        });

        const totalEl = document.getElementById('total');
        if (totalEl) totalEl.value = total.toFixed(2);
        const totalWithVatEl = document.getElementById('total_with_vat');
        if (totalWithVatEl) totalWithVatEl.value = totalWithVat.toFixed(2);

        const totalDisplay = document.getElementById('total_display');
        if (totalDisplay) {
            try {
                const formatted = new Intl.NumberFormat('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(total);
                totalDisplay.textContent = 'Totale netto: € ' + formatted;
            } catch (e) {
                totalDisplay.textContent = 'Totale netto: € ' + (total.toFixed(2).replace('.', ','));
            }
        }

        const totalWithVatDisplay = document.getElementById('total_with_vat_display');
        if (totalWithVatDisplay) {
            try {
                const formatted = new Intl.NumberFormat('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(totalWithVat);
                totalWithVatDisplay.textContent = 'Totale con IVA: € ' + formatted;
            } catch (e) {
                totalWithVatDisplay.textContent = 'Totale con IVA: € ' + (totalWithVat.toFixed(2).replace('.', ','));
            }
        }
    }

    window.updateDdtTotal = updateDdtTotal;

    function updateRowSubtotals(row) {
        if (!row) return;
        const qty = parseFloat(row.querySelector('input[name*="[quantity]"]').value) || 0;
        const price = parseFloat(row.querySelector('input[name*="[price]"]').value) || 0;
        const vat = parseFloat(row.querySelector('[name*="[vat_rate]"]').value) || 0;
        const base = qty * price;
        const withVat = base * (1 + (vat / 100));
        const baseInput = row.querySelector('input[name*="[subtotal]"]');
        const withVatInput = row.querySelector('input[name*="[subtotal_with_vat]"]');
        if (baseInput) baseInput.value = base.toFixed(2);
        if (withVatInput) withVatInput.value = withVat.toFixed(2);
    }

    function getSerialSelect(bottomRow) {
        return bottomRow ? bottomRow.querySelector('select.ddt-serial-select') : null;
    }

    function getSerialRow(bottomRow) {
        return bottomRow ? bottomRow.querySelector('.serial-row') : null;
    }

    function getSerialsForProduct(productId) {
        if (productId == null || productId === '') return [];
        const product = productIndex.byId[String(productId)] || null;
        return product ? normalizeProductSerials(product) : [];
    }

    function parseStoredSelectedValues(selectEl) {
        if (!selectEl || !selectEl.dataset.selectedValues) return [];
        try {
            const parsed = JSON.parse(selectEl.dataset.selectedValues);
            delete selectEl.dataset.selectedValues;
            return Array.isArray(parsed) ? parsed.map((value) => String(value)) : [];
        } catch (e) {
            delete selectEl.dataset.selectedValues;
            return [];
        }
    }

    function getSelectedSerialIds(bottomRow) {
        const selectEl = getSerialSelect(bottomRow);
        if (!selectEl) return [];
        return Array.from(selectEl.selectedOptions || []).map((opt) => String(opt.value));
    }

    function updateSerialDrivenQuantity(bottomRow) {
        if (!bottomRow) return;
        const qtyInput = bottomRow.querySelector('input[name*="[quantity]"]');
        const serialSelect = getSerialSelect(bottomRow);
        const serialRow = getSerialRow(bottomRow);
        const hasSerialUi = !!(serialRow && serialRow.style.display !== 'none' && serialSelect && serialSelect.options.length);

        if (!qtyInput) return;

        qtyInput.readOnly = hasSerialUi;
        qtyInput.classList.toggle('bg-light', hasSerialUi);

        if (!hasSerialUi) {
            return;
        }

        const selectedCount = getSelectedSerialIds(bottomRow).length;
        qtyInput.value = selectedCount > 0 ? String(selectedCount) : '';
        updateRowSubtotals(bottomRow);
        updateDdtTotal();
    }

    function renderSerialOptions(bottomRow, productId, preferredSelectedValues = null) {
        if (!bottomRow) return;

        const serialRow = getSerialRow(bottomRow);
        const serialSelect = getSerialSelect(bottomRow);
        const helpText = bottomRow.querySelector('.serial-help-text');
        if (!serialRow || !serialSelect) return;

        const serials = getSerialsForProduct(productId);
        const currentSelection = Array.isArray(preferredSelectedValues)
            ? preferredSelectedValues.map((value) => String(value))
            : getSelectedSerialIds(bottomRow);

        if (!serials.length) {
            serialSelect.innerHTML = '';
            serialRow.style.display = 'none';
            if (helpText) helpText.textContent = 'Questo articolo non ha serial number associati.';
            updateSerialDrivenQuantity(bottomRow);
            return;
        }

        serialRow.style.display = '';
        serialSelect.innerHTML = '';
        serialSelect.size = Math.min(Math.max(serials.length, 4), 8);

        serials.forEach((serial) => {
            const option = document.createElement('option');
            option.value = serial.id;
            option.textContent = serial.status && serial.status !== 'available'
                ? `${serial.serial_number} — ${String(serial.status).toUpperCase()}`
                : serial.serial_number;

            const selected = currentSelection.includes(String(serial.id));
            const selectable = serial.status === 'available' || selected;
            option.selected = selected;
            option.disabled = !selectable;
            serialSelect.appendChild(option);
        });

        if (helpText) {
            helpText.textContent = 'Per articoli serializzati seleziona un seriale per ogni pezzo spedito.';
        }

        updateSerialDrivenQuantity(bottomRow);
    }

    function getProductIdForTopRow(topRow) {
        const selectEl = topRow ? topRow.querySelector('select[name*="[product_id]"]') : null;
        return selectEl && selectEl.value != null ? String(selectEl.value) : '';
    }

    function findTopRowByProductId(productId, excludeTopRow = null) {
        const pid = productId != null ? String(productId) : '';
        if (!pid) return null;

        const rows = document.querySelectorAll('tr.ddt-item-row-top');
        for (const topRow of rows) {
            if (excludeTopRow && topRow === excludeTopRow) continue;
            if (getProductIdForTopRow(topRow) === pid) return topRow;
        }
        return null;
    }

    function incrementQuantityForTopRow(topRow, amount = 1) {
        const bottomRow = getBottomRowForTopRow(topRow);
        if (!bottomRow) return;

        const qtyInput = bottomRow.querySelector('input[name*="[quantity]"]');
        if (!qtyInput) return;

        const current = parseFloat(qtyInput.value);
        const base = Number.isFinite(current) ? current : 0;
        qtyInput.value = String(base + amount);

        updateRowSubtotals(bottomRow);
        updateDdtTotal();
    }

    function focusTopRow(topRow) {
        if (!topRow) return;
        const bottomRow = getBottomRowForTopRow(topRow);
        const qtyInput = bottomRow ? bottomRow.querySelector('input[name*="[quantity]"]') : null;

        try {
            topRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (e) {
            // ignore
        }

        if (qtyInput) {
            try {
                qtyInput.focus({ preventScroll: true });
            } catch (e) {
                qtyInput.focus();
            }
            if (typeof qtyInput.select === 'function') qtyInput.select();
            return;
        }

        const sel = topRow.querySelector('select[name*="[product_id]"]');
        if (sel) sel.focus();
    }

    function restoreProductSelectValue(selectEl, value) {
        const nextVal = value != null ? String(value) : '';
        if (!selectEl) return;

        if (selectEl._tom) {
            if (nextVal) {
                selectEl._tom.setValue(nextVal, true);
            } else {
                selectEl._tom.clear(true);
            }
        } else {
            selectEl.value = nextVal;
        }

        selectEl.dataset.prevValue = nextVal;
    }

    function clearItemRows(topRow) {
        if (!topRow) return;
        const bottomRow = getBottomRowForTopRow(topRow);

        const productSelect = topRow.querySelector('select[name*="[product_id]"]');
        restoreProductSelectValue(productSelect, '');

        const skuInput = topRow.querySelector('input[name*="[sku]"]');
        if (skuInput) skuInput.value = '';

        const descInput = topRow.querySelector('input[name*="[description]"]');
        if (descInput) descInput.value = '';

        const rowForDetails = bottomRow || topRow;
        const barcodeInput = rowForDetails.querySelector('input[name*="[barcode]"]');
        if (barcodeInput) barcodeInput.value = '';

        const priceInput = rowForDetails.querySelector('input[name*="[price]"]');
        if (priceInput) priceInput.value = '';

        const qtyInput = rowForDetails.querySelector('input[name*="[quantity]"]');
        if (qtyInput) qtyInput.value = '';

        const vatInput = rowForDetails.querySelector('[name*="[vat_rate]"]');
        if (vatInput) vatInput.value = '22';

        const processingInput = rowForDetails.querySelector('input[name*="[processing_type]"]');
        if (processingInput) processingInput.value = '';

        const processingTypeIdInput = rowForDetails.querySelector('select[name*="[processing_type_id]"]');
        if (processingTypeIdInput) processingTypeIdInput.value = '';

        const listinoInput = rowForDetails.querySelector('input[name*="[third_party_price_list_id]"]');
        if (listinoInput) listinoInput.value = '';

        const overriddenInput = rowForDetails.querySelector('input[name*="[price_manually_overridden]"]');
        if (overriddenInput) overriddenInput.value = '0';

        const subtotalInput = rowForDetails.querySelector('input[name*="[subtotal]"]');
        if (subtotalInput) subtotalInput.value = '';

        const subtotalWithVatInput = rowForDetails.querySelector('input[name*="[subtotal_with_vat]"]');
        if (subtotalWithVatInput) subtotalWithVatInput.value = '';

        const serialSelect = getSerialSelect(rowForDetails);
        if (serialSelect) {
            serialSelect.innerHTML = '';
        }

        const serialRow = getSerialRow(rowForDetails);
        if (serialRow) {
            serialRow.style.display = 'none';
        }

        updateDdtTotal();
    }

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[quantity]"], input[name*="[price]"]')) {
            let row = e.target.closest('tr');
            if (row && row.classList.contains('ddt-item-row-top')) {
                row = getBottomRowForTopRow(row);
            }

            if (e.target.matches('input[name*="[price]"]')) {
                const overrideInput = (row || e.target.closest('tr')).querySelector('input[name*="[price_manually_overridden]"]');
                if (overrideInput) overrideInput.value = '1';
            }

            updateRowSubtotals(row);
            updateDdtTotal();
        }
    });

    document.addEventListener('change', function(e) {
        if (!e.target.matches('select[name*="[vat_rate]"]')) return;
        let row = e.target.closest('tr');
        if (row && row.classList.contains('ddt-item-row-top')) {
            row = getBottomRowForTopRow(row);
        }
        updateRowSubtotals(row);
        updateDdtTotal();
    });

    let thirdPartyAvailabilityByProductId = Object.create(null);

    function applyThirdPartyProductAvailabilityFilters() {
        if (!isThirdPartyMode()) return;

        const allowedIds = Object.keys(thirdPartyAvailabilityByProductId).filter((pid) => {
            const row = thirdPartyAvailabilityByProductId[pid];
            const available = row ? parseFloat(row.available_quantity || 0) : 0;
            return available > 0;
        });

        document.querySelectorAll('tr.ddt-item-row-top').forEach((topRow) => {
            const selectEl = topRow.querySelector('select[name*="[product_id]"]');
            if (!selectEl) return;

            const current = (selectEl.value || '').toString();

            Array.from(selectEl.options).forEach((opt) => {
                if (!opt.value) {
                    opt.disabled = false;
                    return;
                }
                const keepCurrent = current && opt.value === current;
                const enabled = keepCurrent || allowedIds.includes(opt.value);
                opt.disabled = !enabled;
            });

            if (selectEl._tom) {
                selectEl._tom.refreshOptions(false);
            }
        });
    }

    function isThirdPartyMode() {
        const checked = document.querySelector('input[name="ddt_type"]:checked');
        return checked && checked.value === 'third_party_outbound';
    }

    function updateThirdPartySectionsVisibility() {
        const show = isThirdPartyMode();
        document.querySelectorAll('.third-party-only').forEach((el) => {
            el.style.display = show ? '' : 'none';
        });
    }

    function inboundAvailabilityUrl(inboundId) {
        const tpl = DATA.thirdPartyInboundAvailabilityUrlTemplate || '';
        return tpl.replace('__INBOUND_ID__', encodeURIComponent(String(inboundId || '')));
    }

    async function refreshInboundOptionsByPrincipal() {
        const principalEl = document.getElementById('principal_customer_id');
        const inboundEl = document.getElementById('inbound_ddt_id');
        if (!principalEl || !inboundEl || !DATA.thirdPartyOpenInboundsUrl) return;

        const principalId = (principalEl.value || '').toString();
        if (!principalId) return;

        const url = new URL(String(DATA.thirdPartyOpenInboundsUrl), window.location.origin);
        url.searchParams.set('principal_customer_id', principalId);

        const res = await fetch(url.toString(), {
            method: 'GET',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });

        if (!res.ok) return;
        const payload = await res.json().catch(() => null);
        const inbounds = payload && Array.isArray(payload.inbounds) ? payload.inbounds : [];

        const currentValue = (inboundEl.value || '').toString();
        inboundEl.innerHTML = '<option value="">-- Seleziona DDT carico --</option>';
        inbounds.forEach((inb) => {
            const opt = document.createElement('option');
            opt.value = String(inb.id);
            opt.textContent = `${inb.document_number} - ${inb.document_date || ''}`;
            opt.dataset.principalId = principalId;
            inboundEl.appendChild(opt);
        });

        if (currentValue && inboundEl.querySelector(`option[value="${cssEscape(currentValue)}"]`)) {
            inboundEl.value = currentValue;
        }
    }

    async function refreshInboundAvailability() {
        const inboundEl = document.getElementById('inbound_ddt_id');
        const hintEl = document.getElementById('thirdPartyAvailabilityHint');
        thirdPartyAvailabilityByProductId = Object.create(null);

        if (!inboundEl || !inboundEl.value) {
            if (hintEl) hintEl.textContent = 'Seleziona un DDT carico per vedere le disponibilità residue.';
            return;
        }

        const url = inboundAvailabilityUrl(inboundEl.value);
        const res = await fetch(url, {
            method: 'GET',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });

        if (!res.ok) {
            if (hintEl) hintEl.textContent = 'Errore nel caricamento disponibilità.';
            return;
        }

        const payload = await res.json().catch(() => null);
        const rows = payload && Array.isArray(payload.rows) ? payload.rows : [];
        rows.forEach((r) => {
            thirdPartyAvailabilityByProductId[String(r.product_id)] = r;
        });

        applyThirdPartyProductAvailabilityFilters();

        if (hintEl) {
            hintEl.textContent = rows.length
                ? `Disponibilità caricata: ${rows.length} articoli nel carico selezionato.`
                : 'Nessuna disponibilità residua sul DDT carico selezionato.';
            hintEl.classList.remove('text-danger');
        }
    }

    function updateAvailabilityHintForRow(bottomRow) {
        if (!isThirdPartyMode() || !bottomRow) return;
        const topRow = bottomRow.previousElementSibling;
        const productId = topRow ? (topRow.querySelector('select[name*="[product_id]"]')?.value || '') : '';
        const qty = parseFloat(bottomRow.querySelector('input[name*="[quantity]"]')?.value || '0') || 0;
        if (!productId) return;

        const availability = thirdPartyAvailabilityByProductId[String(productId)];
        if (!availability) return;

        const hintEl = document.getElementById('thirdPartyAvailabilityHint');
        if (!hintEl) return;

        const available = parseFloat(availability.available_quantity || 0) || 0;
        hintEl.textContent = `Residuo articolo selezionato: ${available.toFixed(3)} (richiesti ${qty.toFixed(3)}).`;
        hintEl.classList.toggle('text-danger', qty > available);
        hintEl.classList.toggle('text-muted', qty <= available);
    }

    async function maybeSuggestThirdPartyPrice(topRow) {
        if (!isThirdPartyMode() || !topRow || !DATA.thirdPartySuggestPriceUrl) return;

        const inboundId = (document.getElementById('inbound_ddt_id')?.value || '').toString();
        if (!inboundId) return;

        const bottomRow = getBottomRowForTopRow(topRow);
        if (!bottomRow) return;

        const processingSelect = bottomRow.querySelector('select[name*="[processing_type_id]"]');
        const processingHidden = bottomRow.querySelector('input[name*="[processing_type]"]');
        if (processingHidden) {
            const selected = processingSelect ? processingSelect.options[processingSelect.selectedIndex] : null;
            processingHidden.value = selected && selected.value ? (selected.textContent || '').trim() : '';
        }

        const productId = (topRow.querySelector('select[name*="[product_id]"]')?.value || '').toString();
        const quantity = parseFloat(bottomRow.querySelector('input[name*="[quantity]"]')?.value || '0') || 0;
        const processingTypeId = parseInt((bottomRow.querySelector('select[name*="[processing_type_id]"]')?.value || '0'), 10) || null;
        const selectedProcessingLabel = bottomRow.querySelector('select[name*="[processing_type_id]"] option:checked')?.textContent || '';
        if (processingHidden) {
            processingHidden.value = processingTypeId ? selectedProcessingLabel.trim() : '';
        }
        const date = (document.getElementById('ddt_date')?.value || '').toString();
        if (!productId || quantity <= 0) return;

        const csrf = DATA.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
        const res = await fetch(DATA.thirdPartySuggestPriceUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {})
            },
            body: JSON.stringify({
                inbound_ddt_id: Number(inboundId),
                product_id: Number(productId),
                quantity,
                processing_type_id: processingTypeId,
                date: date || null,
            })
        });

        const payload = await res.json().catch(() => null);
        if (!res.ok || !payload) {
            const message = payload && payload.message ? payload.message : 'Prezzo non disponibile o quantità non valida.';
            showActionToast(message);
            return;
        }

        const priceInput = bottomRow.querySelector('input[name*="[price]"]');
        const listinoInput = bottomRow.querySelector('input[name*="[third_party_price_list_id]"]');
        const overrideInput = bottomRow.querySelector('input[name*="[price_manually_overridden]"]');
        if (priceInput && payload.price != null) {
            priceInput.value = Number(payload.price).toFixed(2);
            if (overrideInput) overrideInput.value = '0';
        }
        if (listinoInput) listinoInput.value = payload.third_party_price_list_id || '';

        updateRowSubtotals(bottomRow);
        updateDdtTotal();
        updateAvailabilityHintForRow(bottomRow);
    }

    function handleProductSelectChange(e) {
        if (!e.target.matches('select[name*="[product_id]"]')) return;
        if (suppressProductSelectChange) return;
        const topRow = e.target.closest('tr');
        if (!topRow) return;

        const bottomRow = getBottomRowForTopRow(topRow);

        const selectedId = (e.target.value ?? '').toString();

        if (MERGE_DUPLICATE_PRODUCTS && selectedId) {
            const existingTopRow = findTopRowByProductId(selectedId, topRow);
            if (existingTopRow) {
                suppressProductSelectChange = true;
                try {
                    const existingBottomRow = getBottomRowForTopRow(existingTopRow);
                    const existingSerialSelect = getSerialSelect(existingBottomRow);
                    const hasSerialTracking = !!(existingSerialSelect && existingSerialSelect.options.length);

                    if (!hasSerialTracking) {
                        incrementQuantityForTopRow(existingTopRow, 1);
                    }

                    focusTopRow(existingTopRow);

                    const name = getSelectedProductNameFromTopRow(existingTopRow, selectedId) || 'Prodotto';
                    showActionToast(hasSerialTracking
                        ? `${name} già presente: seleziona un altro serial number sulla riga esistente.`
                        : `${name} già presente: quantità incrementata (+1).`);
                    highlightMergedRows(existingTopRow);

                    clearItemRows(topRow);
                } finally {
                    setTimeout(() => { suppressProductSelectChange = false; }, 0);
                }
                return;
            }
        }

        const resolved = selectedId ? (productIndex.byId[selectedId] || null) : null;
        if (!resolved) {
            if (bottomRow) {
                renderSerialOptions(bottomRow, '', []);
            }
            return;
        }

        // Descrizione / SKU / Barcode
        const descInput = topRow.querySelector('input[name*="[description]"]');
        if (descInput) descInput.value = resolved.description || '';

        const skuInput = topRow.querySelector('input[name*="[sku]"]');
        if (skuInput) skuInput.value = resolved.sku || '';

        const barcodeInput = (bottomRow || topRow).querySelector('input[name*="[barcode]"]');
        if (barcodeInput) barcodeInput.value = resolved.barcode || '';

        const resolvedPrice = resolved.selling_price != null ? resolved.selling_price : null;
        const resolvedVat = resolved.vat_rate != null ? resolved.vat_rate : null;

        if (resolvedPrice != null) {
            const priceInput = (bottomRow || topRow).querySelector('input[name*="[price]"]');
            if (priceInput) priceInput.value = resolvedPrice;
        }

        if (resolvedVat != null) {
            const vatInput = (bottomRow || topRow).querySelector('[name*="[vat_rate]"]');
            if (vatInput) vatInput.value = normalizeVatRateValue(resolvedVat);
        }

        const qtyInput = (bottomRow || topRow).querySelector('input[name*="[quantity]"]');
        if (qtyInput && (!qtyInput.value || parseFloat(qtyInput.value) === 0)) qtyInput.value = 1;

        if (bottomRow) {
            const storedSelected = parseStoredSelectedValues(getSerialSelect(bottomRow));
            renderSerialOptions(bottomRow, selectedId, storedSelected);
        }

        if (bottomRow) updateRowSubtotals(bottomRow);
        updateDdtTotal();
        if (bottomRow) updateAvailabilityHintForRow(bottomRow);
        maybeSuggestThirdPartyPrice(topRow).catch(() => {});

        e.target.dataset.prevValue = selectedId;
    }

    document.addEventListener('change', handleProductSelectChange);

    window.removeDdtItemRows = function(buttonEl) {
        const topRow = buttonEl.closest('tr');
        if (!topRow) return;
        const index = topRow.getAttribute('data-item-index');

        const tbody = document.getElementById('itemsBody');
        const bottomRow = tbody ? tbody.querySelector(`tr.ddt-item-row-bottom[data-item-index="${index}"]`) : null;

        if (bottomRow) bottomRow.remove();
        topRow.remove();
        updateDdtTotal();
    };

    function getBaseSequenceForYear(year) {
        const y = Number(year);
        const startYear = Number(ddtNumbering.start_year);
        const configuredStart = Number(ddtNumbering.ddt_start);
        const hasValidStart = Number.isFinite(configuredStart) && configuredStart >= 1;

        if (Number.isFinite(startYear) && startYear === y) {
            return hasValidStart ? Math.floor(configuredStart) : 1;
        }

        return 1;
    }

    // handle predicted DDT number
    function renderPredictedForYear(year) {
        const seqs = (DATA.ddtSeqs && DATA.ddtSeqs[year]) ? (DATA.ddtSeqs[year].map(Number)) : [];
        const baseSeq = getBaseSequenceForYear(year);
        const maxSeq = seqs.length ? Math.max(...seqs) : (baseSeq - 1);

        const missing = [];
        for (let i = baseSeq; i <= maxSeq; i++) {
            if (!seqs.includes(i)) missing.push(i);
        }

        const predictedInput = document.getElementById('predictedDdtInput');
        const selectContainer = document.getElementById('predictedSelectContainer');
        const selectEl = document.getElementById('predictedDdtSelect');
        const currentDdtNumber = (DATA.currentDdtNumber || '').toString();

        if (!selectEl || !predictedInput) return;

        if (missing.length > 0) {
            const vals = [];
            missing.forEach(n => vals.push(`DDT${year}-${String(n).padStart(6, '0')}`));
            const newSeq = Math.max(maxSeq + 1, baseSeq);
            const newVal = `DDT${year}-${String(newSeq).padStart(6, '0')}`;
            vals.push(newVal);

            if (currentDdtNumber && currentDdtNumber.startsWith(`DDT${year}-`) && !vals.includes(currentDdtNumber)) {
                vals.push(currentDdtNumber);
            }

            vals.sort((a, b) => {
                const sa = parseInt(a.split('-').pop(), 10) || 0;
                const sb = parseInt(b.split('-').pop(), 10) || 0;
                return sa - sb;
            });

            selectEl.innerHTML = '';
            vals.forEach(val => {
                const opt = document.createElement('option');
                opt.value = val;
                opt.textContent = val;
                selectEl.appendChild(opt);
            });

            if (currentDdtNumber && currentDdtNumber.startsWith(`DDT${year}-`)) {
                selectEl.value = currentDdtNumber;
            } else {
                selectEl.value = newVal;
            }

            selectContainer.style.display = '';
            document.getElementById('predictedDisplay').style.display = 'none';
            predictedInput.disabled = true;
            selectEl.disabled = false;
        } else {
            const seq = Math.max(maxSeq + 1, baseSeq);
            const predicted = `DDT${year}-${String(seq).padStart(6, '0')}`;

            if (currentDdtNumber && currentDdtNumber.startsWith(`DDT${year}-`)) {
                selectEl.innerHTML = '';
                const curOpt = document.createElement('option');
                curOpt.value = currentDdtNumber;
                curOpt.textContent = currentDdtNumber;
                selectEl.appendChild(curOpt);
                selectEl.value = currentDdtNumber;
                selectContainer.style.display = '';
                document.getElementById('predictedDisplay').style.display = 'none';
                predictedInput.disabled = true;
                selectEl.disabled = false;
            } else {
                predictedInput.value = DATA.nextDdtNumber || predicted;
                predictedInput.disabled = false;
                selectEl.disabled = true;
                selectContainer.style.display = 'none';
                document.getElementById('predictedDisplay').style.display = '';
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        if (typeof flatpickr === 'function') {
            flatpickr('#ddt_date', {
                altInput: true,
                altFormat: 'd/m/Y',
                dateFormat: 'Y-m-d',
                locale: 'it',
                defaultDate: DATA.defaultDate || null
            });
        }
        const addBtn = document.getElementById('addItemBtn');
        if (addBtn) addBtn.addEventListener('click', () => addItemRow());

        // Shipping addresses: load on initial customer + on change
        const customerEl = document.getElementById('customer_name');
        if (customerEl) {
            customerEl.addEventListener('change', function() {
                preferredShippingAddressId = '';
                refreshShippingAddressSelect();
            });
        }

        const ddtTypeEls = document.querySelectorAll('input[name="ddt_type"]');
        ddtTypeEls.forEach((el) => {
            el.addEventListener('change', () => {
                updateThirdPartySectionsVisibility();
                refreshInboundAvailability().catch(() => {});
            });
        });

        const principalEl = document.getElementById('principal_customer_id');
        if (principalEl) {
            principalEl.addEventListener('change', () => {
                refreshInboundOptionsByPrincipal().then(() => refreshInboundAvailability()).catch(() => {});
            });
        }

        const inboundEl = document.getElementById('inbound_ddt_id');
        if (inboundEl) {
            inboundEl.addEventListener('change', function () {
                const selected = inboundEl.options[inboundEl.selectedIndex];
                const principalId = selected && selected.dataset ? (selected.dataset.principalId || '') : '';
                if (principalId && principalEl && !principalEl.value) {
                    principalEl.value = principalId;
                }
                refreshInboundAvailability().catch(() => {});
            });
        }
        // Initial load (create/edit with preselected customer)
        refreshShippingAddressSelect();

        // Init existing product selects (edit view)
        document.querySelectorAll('select.ddt-product-select').forEach(sel => {
            initProductSelect(sel);
            if (sel.value) sel.dispatchEvent(new Event('change', { bubbles: true }));
        });

        updateThirdPartySectionsVisibility();
        refreshInboundAvailability().catch(() => {});
        applyThirdPartyProductAvailabilityFilters();

        // Modal: quick-create product
        const modalEl = document.getElementById(DATA.productModalId || 'ddtProductModal');
        const modalForm = document.getElementById(DATA.productModalFormId || 'ddtProductModalForm');
        const modalSaveBtn = document.getElementById(DATA.productModalSaveBtnId || 'ddtProductModalSaveBtn');
        const modalError = document.getElementById(DATA.productModalErrorId || 'ddtProductModalError');
        if (modalEl && modalForm && modalSaveBtn) {
            const bsModal = (window.bootstrap && window.bootstrap.Modal) ? window.bootstrap.Modal.getOrCreateInstance(modalEl) : null;

            function setModalError(msg) {
                if (!modalError) return;
                if (!msg) {
                    modalError.classList.add('d-none');
                    modalError.textContent = '';
                    return;
                }
                modalError.textContent = msg;
                modalError.classList.remove('d-none');
            }

            async function createProductFromModal() {
                setModalError(null);
                modalSaveBtn.disabled = true;
                modalSaveBtn.textContent = 'Creazione...';

                try {
                    if (!DATA.productStoreUrl) throw new Error('URL di creazione prodotto non configurato.');

                    const formData = new FormData(modalForm);

                    // checkbox: if unchecked, FormData omits it
                    if (!formData.has('is_active')) {
                        formData.append('is_active', '0');
                    } else {
                        formData.set('is_active', '1');
                    }

                    const csrf = DATA.csrfToken || (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'));
                    if (csrf) formData.append('_token', csrf);

                    const res = await fetch(DATA.productStoreUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    });

                    const payload = await res.json().catch(() => null);
                    if (!res.ok) {
                        if (payload && payload.errors) {
                            const firstKey = Object.keys(payload.errors)[0];
                            const firstMsg = firstKey ? payload.errors[firstKey][0] : 'Dati non validi.';
                            throw new Error(firstMsg);
                        }
                        throw new Error((payload && payload.message) ? payload.message : 'Errore durante la creazione del prodotto.');
                    }

                    const created = payload && payload.product ? payload.product : null;
                    if (!created || created.id == null) throw new Error('Risposta non valida dal server.');

                    productCatalog.unshift(created);
                    rebuildProductIndex();

                    document.querySelectorAll('select.ddt-product-select').forEach(sel => {
                        const exists = Array.from(sel.options).some(o => o.value === String(created.id));
                        const label = optionLabelForProduct(created);
                        const name = displayNameForProduct(created);

                        if (sel._tom) {
                            sel._tom.addOption({ value: String(created.id), text: label, name });
                            sel._tom.refreshOptions(false);
                        }

                        if (!exists) {
                            const opt = document.createElement('option');
                            opt.value = String(created.id);
                            opt.textContent = label;
                            opt.dataset.name = name;
                            sel.appendChild(opt);
                        }
                    });

                    const lastSel = window.DDT_UI && window.DDT_UI.lastProductSelectEl ? window.DDT_UI.lastProductSelectEl : (document.querySelector('select.ddt-product-select') || null);
                    if (lastSel) {
                        if (lastSel._tom) {
                            lastSel._tom.setValue(String(created.id), true);
                        } else {
                            lastSel.value = String(created.id);
                            lastSel.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }

                    modalForm.reset();
                    const isActive = modalForm.querySelector('input[name="is_active"]');
                    if (isActive) isActive.checked = true;
                    if (bsModal) bsModal.hide();
                } catch (err) {
                    const msg = err && err.message ? err.message : 'Errore durante la creazione del prodotto.';
                    setModalError(msg);
                } finally {
                    modalSaveBtn.disabled = false;
                    modalSaveBtn.textContent = 'Crea prodotto';
                }
            }

            modalSaveBtn.addEventListener('click', createProductFromModal);
        }

        // initialize predicted DDT number based on date
        const dateEl = document.getElementById('ddt_date');
        const dateVal = dateEl ? dateEl.value : null;
        const year = dateVal ? new Date(dateVal).getFullYear() : new Date().getFullYear();
        renderPredictedForYear(year);

        // initialize totals and recalculate existing rows
        document.querySelectorAll('#itemsBody tr.ddt-item-row-bottom').forEach(row => updateRowSubtotals(row));
        updateDdtTotal();
    });

    document.addEventListener('change', function (e) {
        if (e.target.matches('select.ddt-serial-select')) {
            const row = e.target.closest('tr');
            const bottomRow = row && row.classList.contains('ddt-item-row-top') ? getBottomRowForTopRow(row) : row;
            if (!bottomRow) return;

            updateSerialDrivenQuantity(bottomRow);
            updateAvailabilityHintForRow(bottomRow);
            return;
        }

        if (e.target.matches('input[name*="[quantity]"]') || e.target.matches('select[name*="[processing_type_id]"]')) {
            const row = e.target.closest('tr');
            const bottomRow = row && row.classList.contains('ddt-item-row-top') ? getBottomRowForTopRow(row) : row;
            if (!bottomRow) return;

            const topRow = bottomRow.previousElementSibling;
            updateAvailabilityHintForRow(bottomRow);
            maybeSuggestThirdPartyPrice(topRow).catch(() => {});
        }
    });

    const dateEl = document.getElementById('ddt_date');
    if (dateEl) {
        dateEl.addEventListener('change', function(e) {
            const val = e.target.value;
            const year = val ? new Date(val).getFullYear() : new Date().getFullYear();
            if (typeof renderPredictedForYear === 'function') renderPredictedForYear(year);
        });
    }
})();
