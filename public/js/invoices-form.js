(function() {
    const DATA = window.INVOICE_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productCatalog = Array.isArray(DATA.productCatalog) ? DATA.productCatalog : [];
    const invoiceNumbering = DATA.invoiceNumbering || {};
    const NATURE_OPTIONS = Array.isArray(DATA.natures) ? DATA.natures : [];
    const VAT_CODE_OPTIONS = Array.isArray(DATA.vatCodes) ? DATA.vatCodes : [];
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

    function renderNatureOptions(selectedValue) {
        const selected = selectedValue != null ? String(selectedValue) : '';
        const options = ['<option value="">-- Seleziona natura --</option>'];

        NATURE_OPTIONS.forEach((nature) => {
            if (!nature || nature.id == null) return;
            const id = String(nature.id);
            const nome = nature.nome != null ? String(nature.nome) : '';
            const rifLegge = nature.rif_legge != null ? String(nature.rif_legge) : '';
            const optionTitle = rifLegge.replace(/"/g, '&quot;');
            const label = nome.replace(/"/g, '&quot;');
            options.push(`<option value="${id}" title="${optionTitle}" data-rif-legge="${optionTitle}"${id === selected ? ' selected' : ''}>${label}</option>`);
        });

        return options.join('');
    }

    function renderVatCodeOptions(selectedValue) {
        const selected = selectedValue != null ? String(selectedValue) : '';
        const options = ['<option value="">—</option>'];

        VAT_CODE_OPTIONS.forEach((vatCode) => {
            if (!vatCode || vatCode.id == null) return;
            const id = String(vatCode.id);
            const code = vatCode.code != null ? String(vatCode.code) : '';
            const description = vatCode.description != null ? String(vatCode.description) : '';
            const rate = vatCode.rate != null ? String(vatCode.rate) : '';
            const nature = vatCode.nature != null ? String(vatCode.nature) : '';
            const label = `${code} - ${description}`.replace(/"/g, '&quot;');
            options.push(`<option value="${id}" data-rate="${rate}" data-nature="${nature}"${id === selected ? ' selected' : ''}>${label}</option>`);
        });

        return options.join('');
    }
    function updateNatureSelectTitle(selectEl) {
        if (!selectEl) return;
        const selectedOption = selectEl.options && selectEl.selectedIndex >= 0
            ? selectEl.options[selectEl.selectedIndex]
            : null;
        const title = selectedOption ? (selectedOption.getAttribute('data-rif-legge') || selectedOption.getAttribute('title') || '') : '';
        selectEl.title = title;
    }


    function isZeroVatRate(value) {
        const numeric = parseFloat(value);
        return !Number.isNaN(numeric) && Math.abs(numeric) < 0.000001;
    }

    // Shipping address select (loaded dynamically when customer changes)
    const customerSelectEl = document.getElementById('customer_name');
    const shippingSelectEl = document.getElementById('shipping_address_id');
    const paymentMethodSelectEl = document.getElementById('payment_method_id');
    let lastShippingFetchToken = 0;

    // UX: if a product is selected twice, merge by incrementing quantity on the existing row
    // and moving focus there (instead of allowing duplicates).
    const MERGE_DUPLICATE_PRODUCTS = true;
    let suppressProductSelectChange = false;

    let toastHideTimeoutId = null;
    let toastInstance = null;

    const isAdvanceEl = document.getElementById('is_advance');
    const advanceAmountGroupEl = document.getElementById('advanceAmountGroup');
    const advanceAmountInputEl = document.getElementById('advance_amount');
    const isFinalInvoiceEl = document.getElementById('is_final_invoice');
    const finalToggleGroupEl = document.getElementById('finalInvoiceToggleGroup');
    const advanceInvoicesGroupEl = document.getElementById('advanceInvoicesGroup');
    const advanceInvoicesSelectEl = document.getElementById('advance_invoice_ids');
    const finalResidualDisplayEl = document.getElementById('finalResidualDisplay');
    const residualAmountDisplayEl = document.getElementById('residual_amount_display');
    const itemsSectionHeaderEl = document.getElementById('itemsSectionHeader');
    const itemsTableEl = document.getElementById('itemsTable');
    const addItemBtnEl = document.getElementById('addItemBtn');
    const newProductBtnEl = document.getElementById('newProductBtn');
    const invoiceFormEl = document.getElementById('invoiceForm');

    function ensureNatureValidationAlert() {
        if (!invoiceFormEl) return null;

        let alertEl = document.getElementById('invoiceNatureValidationAlert');
        if (alertEl) return alertEl;

        alertEl = document.createElement('div');
        alertEl.id = 'invoiceNatureValidationAlert';
        alertEl.className = 'alert alert-danger d-none';
        alertEl.setAttribute('role', 'alert');

        const firstTable = document.getElementById('itemsTable');
        if (firstTable && firstTable.parentNode) {
            firstTable.parentNode.insertBefore(alertEl, firstTable);
        } else {
            invoiceFormEl.insertBefore(alertEl, invoiceFormEl.firstChild);
        }

        return alertEl;
    }

    function setNatureValidationMessage(message) {
        const alertEl = ensureNatureValidationAlert();
        if (!alertEl) return;

        if (!message) {
            alertEl.textContent = '';
            alertEl.classList.add('d-none');
            return;
        }

        alertEl.textContent = message;
        alertEl.classList.remove('d-none');
    }

    function getBaseSequenceForYear(year) {
        const y = Number(year);
        const startYear = Number(invoiceNumbering.start_year);
        const configuredStart = Number(invoiceNumbering.invoice_start);
        const hasValidStart = Number.isFinite(configuredStart) && configuredStart >= 1;

        if (Number.isFinite(startYear) && startYear === y) {
            return hasValidStart ? Math.floor(configuredStart) : 1;
        }

        return 1;
    }

    function cssEscape(value) {
        const v = value != null ? String(value) : '';
        if (typeof CSS !== 'undefined' && CSS && typeof CSS.escape === 'function') return CSS.escape(v);
        return v.replace(/[^a-zA-Z0-9_-]/g, '\\$&');
    }

    function setShippingSelectState({ disabled, options, value } = {}) {
        if (!shippingSelectEl) return;
        if (Array.isArray(options)) {
            shippingSelectEl.innerHTML = '';
            options.forEach(o => {
                const opt = document.createElement('option');
                opt.value = o.value != null ? String(o.value) : '';
                opt.textContent = o.label != null ? String(o.label) : '';
                shippingSelectEl.appendChild(opt);
            });
        }
        if (value !== undefined && value !== null) {
            shippingSelectEl.value = String(value);
        }
        if (disabled !== undefined) {
            shippingSelectEl.disabled = !!disabled;
        }
    }

    function getSelectedCustomerPaymentMethodId() {
        if (!customerSelectEl || !customerSelectEl.selectedOptions || !customerSelectEl.selectedOptions.length) {
            return '';
        }

        return (customerSelectEl.selectedOptions[0].dataset.paymentMethodId || '').toString();
    }

    function applyCustomerPaymentMethod(paymentMethodId, { force = false } = {}) {
        if (!paymentMethodSelectEl) return;

        const nextValue = (paymentMethodId || '').toString();
        if (!nextValue) {
            if (force) {
                paymentMethodSelectEl.value = '';
            }
            return;
        }

        if (force || !paymentMethodSelectEl.value) {
            paymentMethodSelectEl.value = nextValue;
        }
    }

    async function loadShippingAddressesForCustomerName(customerName) {
        if (!DATA.customerShippingAddressesUrl) {
            throw new Error('URL indirizzi di spedizione non configurato.');
        }

        const url = new URL(DATA.customerShippingAddressesUrl, window.location.origin);
        url.searchParams.set('customer_name', customerName);

        const res = await fetch(url.toString(), {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        const payload = await res.json().catch(() => null);
        if (!res.ok) {
            const msg = (payload && payload.message) ? payload.message : 'Errore durante il caricamento indirizzi.';
            throw new Error(msg);
        }

        return payload;
    }

    async function refreshShippingAddressSelect(customerName, preferredSelectedId) {
        if (!shippingSelectEl) return;

        const name = (customerName != null ? String(customerName) : '').trim();
        if (!name) {
            setShippingSelectState({
                disabled: true,
                options: [{ value: '', label: '-- Seleziona prima un cliente --' }],
                value: ''
            });
            return;
        }

        const token = ++lastShippingFetchToken;
        setShippingSelectState({
            disabled: true,
            options: [{ value: '', label: 'Caricamento indirizzi...' }],
            value: ''
        });

        try {
            const payload = await loadShippingAddressesForCustomerName(name);
            if (token !== lastShippingFetchToken) return;

            const addresses = (payload && Array.isArray(payload.addresses)) ? payload.addresses : [];
            if (!addresses.length) {
                setShippingSelectState({
                    disabled: true,
                    options: [{ value: '', label: 'Nessun indirizzo di spedizione per questo cliente.' }],
                    value: ''
                });
                return;
            }

            const opts = [{ value: '', label: '-- Seleziona un indirizzo di spedizione --' }];
            addresses.forEach(a => {
                const label = a && a.label ? String(a.label) : 'Indirizzo';
                opts.push({ value: a && a.id != null ? String(a.id) : '', label });
            });

            setShippingSelectState({ disabled: false, options: opts, value: '' });

            const preferred = preferredSelectedId != null && String(preferredSelectedId).trim() !== ''
                ? String(preferredSelectedId)
                : (DATA.selectedShippingAddressId != null ? String(DATA.selectedShippingAddressId) : '');

            if (preferred && addresses.some(a => String(a.id) === preferred)) {
                shippingSelectEl.value = preferred;
                return;
            }

            const def = addresses.find(a => a && a.is_default);
            if (def && def.id != null) {
                shippingSelectEl.value = String(def.id);
            }
        } catch (e) {
            if (token !== lastShippingFetchToken) return;
            setShippingSelectState({
                disabled: true,
                options: [{ value: '', label: 'Errore caricamento indirizzi.' }],
                value: ''
            });
            // eslint-disable-next-line no-console
            console.error(e);
        }
    }

    function ensureActionToastEls() {
        const toastId = 'invoiceMergeToast';
        const containerId = 'invoiceToastContainer';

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

    function rebuildProductIndex() {
        productIndex.byId = Object.create(null);
        productCatalog.forEach(p => {
            if (p && p.id != null) productIndex.byId[String(p.id)] = p;
        });
    }

    rebuildProductIndex();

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

        // Enrich options with data-name from the underlying <option>
        try {
            Array.from(selectEl.options).forEach(opt => {
                if (!opt.value) return;
                const name = opt.dataset && opt.dataset.name ? opt.dataset.name : null;
                if (name) {
                    ts.updateOption(opt.value, { value: opt.value, text: opt.textContent, name });
                }
            });
        } catch (e) {
            // ignore
        }

        selectEl.dataset.tsInitialized = '1';
        selectEl._tom = ts;
        selectEl.dataset.prevValue = (selectEl.value ?? '').toString();

        selectEl.addEventListener('focus', () => {
            window.INVOICE_UI = window.INVOICE_UI || {};
            window.INVOICE_UI.lastProductSelectEl = selectEl;
            selectEl.dataset.prevValue = (selectEl.value ?? '').toString();
        });
    }

    function getBottomRowForTopRow(topRow) {
        if (!topRow) return null;
        const index = topRow.getAttribute('data-item-index');
        const next = topRow.nextElementSibling;
        if (next && next.matches(`tr.invoice-item-row-bottom[data-item-index="${index}"]`)) return next;
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return null;
        return tbody.querySelector(`tr.invoice-item-row-bottom[data-item-index="${index}"]`);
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

    function createTopRow(index, productId = '', sku = '', description = '') {
        const row = document.createElement('tr');
        row.className = 'invoice-item-row-top border-bottom-0';
        row.setAttribute('data-item-index', String(index));
        row.style.borderTop = '4px solid var(--bs-secondary)';
        row.innerHTML = `
            <td>
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label mb-1">Prodotto</label>
                        <select class="form-control invoice-product-select" name="items[${index}][product_id]" required>
                            ${buildProductOptionsHtml(productId)}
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
                <button type="button" class="btn btn-danger btn-sm" onclick="window.removeInvoiceItemRows && window.removeInvoiceItemRows(this);">Rimuovi</button>
            </td>
        `;
        return row;
    }

    function createBottomRow(index, barcode = '', quantity = '', price = '', vat_rate = '', subtotal = '', nature_id = '', codice_iva_id = '') {
        const row = document.createElement('tr');
        row.className = 'invoice-item-row-bottom table-light border-top-0';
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
                    <div class="col-md-1">
                        <label class="form-label mb-1">Q.tà</label>
                        <input type="number" step="0.001" min="0.001" class="form-control" name="items[${index}][quantity]" value="${quantity}" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label mb-1">IVA</label>
                        <select class="form-select" name="items[${index}][vat_rate]">
                            ${renderVatRateOptions(vat_rate)}
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">Codice IVA</label>
                        <select class="form-select" name="items[${index}][codice_iva_id]" data-vat-code-select>
                            ${renderVatCodeOptions(codice_iva_id)}
                        </select>
                    </div>
                    <div class="col-md-2" data-nature-wrapper>
                        <label class="form-label mb-1">Natura IVA</label>
                        <select class="form-select" name="items[${index}][nature_id]">
                            ${renderNatureOptions(nature_id)}
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">Subtotale</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][subtotal]" value="${subtotal}" required readonly>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label mb-1">Subtotale (con IVA)</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][subtotal_with_vat]" value="" readonly>
                    </div>
                </div>
            </td>
        `;
        updateNatureFieldVisibility(row);
        return row;
    }

    function addItemRow(productId = '', quantity = 1, price = 0, vat_rate = '22.00', subtotal = 0, sku = '', barcode = '', description = '', nature_id = '', codice_iva_id = '') {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return;

        itemIndex = computeNextIndexFromDom();
        const topRow = createTopRow(itemIndex, productId, sku, description);
        const bottomRow = createBottomRow(itemIndex, barcode, quantity, price, vat_rate, subtotal, nature_id, codice_iva_id);

        // Inserisci in alto (come Quote/Ordini)
        if (tbody.firstChild) {
            tbody.insertBefore(bottomRow, tbody.firstChild);
            tbody.insertBefore(topRow, bottomRow);
        } else {
            tbody.appendChild(topRow);
            tbody.appendChild(bottomRow);
        }

        itemIndex++;

        const productSelect = topRow.querySelector('select.invoice-product-select');
        if (productSelect) {
            initProductSelect(productSelect);
            if (productSelect.value) {
                productSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        updateRowSubtotals(bottomRow);
        updateInvoiceTotal();
    }

    function updateInvoiceTotal() {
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

        updateResidualAmount();
    }

    window.updateInvoiceTotal = updateInvoiceTotal;

    function formatCurrency(value) {
        const val = Number.isFinite(value) ? value : 0;
        try {
            return new Intl.NumberFormat('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(val);
        } catch (e) {
            return val.toFixed(2).replace('.', ',');
        }
    }

    function updateResidualAmount() {
        if (!residualAmountDisplayEl) return;
        const totalEl = document.getElementById('total');
        const invoiceTotal = totalEl ? (parseFloat(totalEl.value) || 0) : 0;

        let advancesTotal = 0;
        if (advanceInvoicesSelectEl) {
            Array.from(advanceInvoicesSelectEl.selectedOptions || []).forEach((opt) => {
                advancesTotal += parseFloat(opt.dataset.amount || '0') || 0;
            });
        }

        const residual = Math.max(0, invoiceTotal - advancesTotal);
        residualAmountDisplayEl.textContent = `€ ${formatCurrency(residual)}`;
    }

    function updateAdvanceAmountAsTotal() {
        if (!isAdvanceEl || !isAdvanceEl.checked) return;
        const amount = parseFloat((advanceAmountInputEl && advanceAmountInputEl.value) ? advanceAmountInputEl.value : '0') || 0;

        const totalEl = document.getElementById('total');
        const totalWithVatEl = document.getElementById('total_with_vat');
        const totalDisplay = document.getElementById('total_display');
        const totalWithVatDisplay = document.getElementById('total_with_vat_display');

        if (totalEl) totalEl.value = amount.toFixed(2);
        if (totalWithVatEl) totalWithVatEl.value = amount.toFixed(2);
        if (totalDisplay) totalDisplay.textContent = `Totale netto: € ${formatCurrency(amount)}`;
        if (totalWithVatDisplay) totalWithVatDisplay.textContent = `Totale con IVA: € ${formatCurrency(amount)}`;

        updateResidualAmount();
    }

    function applyAdvanceInvoiceUiState() {
        const isAdvance = !!(isAdvanceEl && isAdvanceEl.checked);
        const isFinal = !!(isFinalInvoiceEl && isFinalInvoiceEl.checked);

        if (advanceAmountGroupEl) advanceAmountGroupEl.style.display = isAdvance ? '' : 'none';
        if (itemsSectionHeaderEl) itemsSectionHeaderEl.style.display = isAdvance ? 'none' : '';
        if (itemsTableEl) itemsTableEl.style.display = isAdvance ? 'none' : '';
        if (addItemBtnEl) addItemBtnEl.style.display = isAdvance ? 'none' : '';
        if (newProductBtnEl) newProductBtnEl.style.display = isAdvance ? 'none' : '';

        if (finalToggleGroupEl) finalToggleGroupEl.style.display = isAdvance ? 'none' : '';
        if (advanceInvoicesGroupEl) advanceInvoicesGroupEl.style.display = (!isAdvance && isFinal) ? '' : 'none';
        if (finalResidualDisplayEl) finalResidualDisplayEl.style.display = (!isAdvance && isFinal) ? '' : 'none';

        if (isAdvance && isFinalInvoiceEl) {
            isFinalInvoiceEl.checked = false;
        }

        if (isAdvance) {
            if (advanceInvoicesSelectEl) {
                Array.from(advanceInvoicesSelectEl.options || []).forEach((opt) => {
                    opt.selected = false;
                });
            }
            updateAdvanceAmountAsTotal();
        } else {
            updateResidualAmount();
        }
    }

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
        updateNatureFieldVisibility(row);
    }

    function updateNatureFieldVisibility(row) {
        if (!row) return;
        const vatInput = row.querySelector('[name*="[vat_rate]"]');
        const natureWrapper = row.querySelector('[data-nature-wrapper]');
        const natureInput = row.querySelector('select[name*="[nature_id]"]');
        const shouldShow = vatInput ? isZeroVatRate(vatInput.value) : false;

        if (natureWrapper) {
            natureWrapper.style.display = shouldShow ? '' : 'none';
        }

        if (natureInput) {
            natureInput.disabled = !shouldShow;
            if (!shouldShow) {
                natureInput.value = '';
            }
            natureInput.classList.remove('is-invalid');
            updateNatureSelectTitle(natureInput);
        }
    }

    function applyVatCodeSelection(row, selectEl) {
        if (!row || !selectEl) return;
        const option = selectEl.options && selectEl.selectedIndex >= 0 ? selectEl.options[selectEl.selectedIndex] : null;
        if (!option || !option.value) return;

        const rate = option.getAttribute('data-rate') || '';
        const nature = option.getAttribute('data-nature') || '';
        const vatInput = row.querySelector('select[name*="[vat_rate]"]');
        const natureInput = row.querySelector('select[name*="[nature_id]"]');

        if (vatInput && rate !== '') {
            vatInput.value = normalizeVatRateValue(rate);
        }

        if (natureInput) {
            if (isZeroVatRate(rate)) {
                const natureMatch = Array.from(natureInput.options || []).find((optionEl) => {
                    const text = (optionEl.textContent || '').trim();
                    return text === nature;
                });
                natureInput.value = natureMatch ? natureMatch.value : '';
            } else {
                natureInput.value = '';
            }
            updateNatureSelectTitle(natureInput);
        }

        updateNatureFieldVisibility(row);
        updateRowSubtotals(row);
        updateInvoiceTotal();
    }

    function validateNatureRequirements() {
        const bottomRows = document.querySelectorAll('#itemsBody tr.invoice-item-row-bottom');
        let firstInvalidInput = null;

        bottomRows.forEach((row) => {
            const vatInput = row.querySelector('select[name*="[vat_rate]"]');
            const natureInput = row.querySelector('select[name*="[nature_id]"]');
            const productTopRow = row.previousElementSibling && row.previousElementSibling.classList.contains('invoice-item-row-top')
                ? row.previousElementSibling
                : null;
            const productInput = productTopRow ? productTopRow.querySelector('select[name*="[product_id]"]') : null;
            const hasProduct = !!(productInput && String(productInput.value || '').trim() !== '');
            const requiresNature = hasProduct && vatInput && isZeroVatRate(vatInput.value);
            const hasNature = !!(natureInput && String(natureInput.value || '').trim() !== '');

            if (natureInput) {
                const isInvalid = requiresNature && !hasNature;
                natureInput.classList.toggle('is-invalid', isInvalid);
                if (isInvalid && !firstInvalidInput) {
                    firstInvalidInput = natureInput;
                }
            }
        });

        if (firstInvalidInput) {
            setNatureValidationMessage('Compila la natura IVA per tutte le righe con IVA pari a 0.');
            try {
                firstInvalidInput.focus({ preventScroll: true });
            } catch (e) {
                firstInvalidInput.focus();
            }
            try {
                firstInvalidInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } catch (e) {
                // ignore
            }
            return false;
        }

        setNatureValidationMessage(null);
        return true;
    }

    function getProductIdForTopRow(topRow) {
        const selectEl = topRow ? topRow.querySelector('select[name*="[product_id]"]') : null;
        return selectEl && selectEl.value != null ? String(selectEl.value) : '';
    }

    function findTopRowByProductId(productId, excludeTopRow = null) {
        const pid = productId != null ? String(productId) : '';
        if (!pid) return null;

        const rows = document.querySelectorAll('tr.invoice-item-row-top');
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
        updateInvoiceTotal();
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

        const natureInput = rowForDetails.querySelector('select[name*="[nature_id]"]');
        if (natureInput) natureInput.value = '';

        const subtotalInput = rowForDetails.querySelector('input[name*="[subtotal]"]');
        if (subtotalInput) subtotalInput.value = '';

        const subtotalWithVatInput = rowForDetails.querySelector('input[name*="[subtotal_with_vat]"]');
        if (subtotalWithVatInput) subtotalWithVatInput.value = '';

        updateInvoiceTotal();
    }

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[quantity]"], input[name*="[price]"]')) {
            let row = e.target.closest('tr');
            if (row && row.classList.contains('invoice-item-row-top')) {
                row = getBottomRowForTopRow(row);
            }
            updateRowSubtotals(row);
            updateInvoiceTotal();
        }
    });

    document.addEventListener('change', function(e) {
        if (!e.target.matches('select[name*="[vat_rate]"]')) return;
        let row = e.target.closest('tr');
        if (row && row.classList.contains('invoice-item-row-top')) {
            row = getBottomRowForTopRow(row);
        }
        updateNatureFieldVisibility(row);
        updateRowSubtotals(row);
        updateInvoiceTotal();
    });

    document.addEventListener('change', function(e) {
        if (!e.target.matches('select[name*="[nature_id]"]')) return;
        e.target.classList.remove('is-invalid');
        updateNatureSelectTitle(e.target);
        validateNatureRequirements();
    });

    document.addEventListener('change', function(e) {
        if (!e.target.matches('select[data-vat-code-select]')) return;
        let row = e.target.closest('tr');
        if (row && row.classList.contains('invoice-item-row-top')) {
            row = getBottomRowForTopRow(row);
        }
        applyVatCodeSelection(row, e.target);
    });

    function handleProductSelectChange(e) {
        if (!e.target.matches('select[name*="[product_id]"]')) return;
        if (suppressProductSelectChange) return;

        const row = e.target.closest('tr');
        if (!row) return;

        const bottomRow = getBottomRowForTopRow(row);
        const selectedId = (e.target.value ?? '').toString();

        if (MERGE_DUPLICATE_PRODUCTS && selectedId) {
            const existingTopRow = findTopRowByProductId(selectedId, row);
            if (existingTopRow) {
                suppressProductSelectChange = true;
                try {
                    incrementQuantityForTopRow(existingTopRow, 1);
                    focusTopRow(existingTopRow);

                    const name = getSelectedProductNameFromTopRow(existingTopRow, selectedId) || 'Prodotto';
                    showActionToast(`${name} già presente: quantità incrementata (+1).`);
                    highlightMergedRows(existingTopRow);

                    clearItemRows(row);
                } finally {
                    setTimeout(() => { suppressProductSelectChange = false; }, 0);
                }
                return;
            }
        }

        const resolved = selectedId ? (productIndex.byId[selectedId] || null) : null;
        if (!resolved) return;

        const descInput = row.querySelector('input[name*="[description]"]');
        if (descInput) descInput.value = resolved.description || '';

        const skuInput = row.querySelector('input[name*="[sku]"]');
        if (skuInput) skuInput.value = resolved.sku || '';

        const barcodeInput = (bottomRow || row).querySelector('input[name*="[barcode]"]');
        if (barcodeInput) barcodeInput.value = resolved.barcode || '';

        const resolvedPrice = resolved.selling_price != null ? resolved.selling_price : null;
        const resolvedVat = resolved.vat_rate != null ? resolved.vat_rate : null;
        const resolvedNatureId = resolved.nature_id != null ? String(resolved.nature_id) : '';

        if (resolvedPrice != null) {
            const priceInput = (bottomRow || row).querySelector('input[name*="[price]"]');
            if (priceInput) priceInput.value = resolvedPrice;
        }

        if (resolvedVat != null) {
            const vatInput = (bottomRow || row).querySelector('[name*="[vat_rate]"]');
            if (vatInput) vatInput.value = normalizeVatRateValue(resolvedVat);
        }

        const natureInput = (bottomRow || row).querySelector('select[name*="[nature_id]"]');
        if (natureInput) {
            if (isZeroVatRate(resolvedVat)) {
                natureInput.value = resolvedNatureId;
            } else {
                natureInput.value = '';
            }
            updateNatureSelectTitle(natureInput);
        }

        const vatCodeInput = (bottomRow || row).querySelector('select[name*="[codice_iva_id]"]');
        if (vatCodeInput) {
            vatCodeInput.value = '';
        }

        const qtyInput = (bottomRow || row).querySelector('input[name*="[quantity]"]');
        if (qtyInput && (!qtyInput.value || parseFloat(qtyInput.value) === 0)) qtyInput.value = 1;

        if (bottomRow) updateNatureFieldVisibility(bottomRow);
        if (bottomRow) updateRowSubtotals(bottomRow);
        updateInvoiceTotal();

        e.target.dataset.prevValue = selectedId;
    }

    document.addEventListener('change', handleProductSelectChange);

    window.removeInvoiceItemRows = function(buttonEl) {
        const topRow = buttonEl.closest('tr');
        if (!topRow) return;
        const index = topRow.getAttribute('data-item-index');

        const tbody = document.getElementById('itemsBody');
        const bottomRow = tbody ? tbody.querySelector(`tr.invoice-item-row-bottom[data-item-index="${index}"]`) : null;

        if (bottomRow) bottomRow.remove();
        topRow.remove();
        updateInvoiceTotal();
    };

    // handle predicted invoice number
    function renderPredictedForYear(year) {
        const seqs = (DATA.invoiceSeqs && DATA.invoiceSeqs[year]) ? (DATA.invoiceSeqs[year].map(Number)) : [];
        const baseSeq = getBaseSequenceForYear(year);
        const maxSeq = seqs.length ? Math.max(...seqs) : (baseSeq - 1);

        const missing = [];
        for (let i = baseSeq; i <= maxSeq; i++) {
            if (!seqs.includes(i)) missing.push(i);
        }

        const predictedInput = document.getElementById('predictedInvoiceInput');
        const selectContainer = document.getElementById('predictedSelectContainer');
        const selectEl = document.getElementById('predictedInvoiceSelect');
        const currentInvoiceNumber = (DATA.currentInvoiceNumber || '').toString();

        if (!selectEl || !predictedInput) return;

        if (missing.length > 0) {
            const vals = [];
            missing.forEach(n => vals.push(`FAT${year}-${String(n).padStart(6, '0')}`));
            const newSeq = Math.max(maxSeq + 1, baseSeq);
            const newVal = `FAT${year}-${String(newSeq).padStart(6, '0')}`;
            vals.push(newVal);

            if (currentInvoiceNumber && currentInvoiceNumber.startsWith(`FAT${year}-`) && !vals.includes(currentInvoiceNumber)) {
                vals.push(currentInvoiceNumber);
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

            if (currentInvoiceNumber && currentInvoiceNumber.startsWith(`FAT${year}-`)) {
                selectEl.value = currentInvoiceNumber;
            } else {
                selectEl.value = newVal;
            }

            selectContainer.style.display = '';
            document.getElementById('predictedDisplay').style.display = 'none';
            predictedInput.disabled = true;
            selectEl.disabled = false;
        } else {
            const seq = Math.max(maxSeq + 1, baseSeq);
            const predicted = `FAT${year}-${String(seq).padStart(6, '0')}`;

            if (currentInvoiceNumber && currentInvoiceNumber.startsWith(`FAT${year}-`)) {
                selectEl.innerHTML = '';
                const curOpt = document.createElement('option');
                curOpt.value = currentInvoiceNumber;
                curOpt.textContent = currentInvoiceNumber;
                selectEl.appendChild(curOpt);
                selectEl.value = currentInvoiceNumber;
                selectContainer.style.display = '';
                document.getElementById('predictedDisplay').style.display = 'none';
                predictedInput.disabled = true;
                selectEl.disabled = false;
            } else {
                predictedInput.value = DATA.nextInvoiceNumber || predicted;
                predictedInput.disabled = false;
                selectEl.disabled = true;
                selectContainer.style.display = 'none';
                document.getElementById('predictedDisplay').style.display = '';
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        if (customerSelectEl && shippingSelectEl) {
            const initialName = (customerSelectEl.value || DATA.initialCustomerName || '').trim();
            refreshShippingAddressSelect(initialName, DATA.selectedShippingAddressId || null);
            applyCustomerPaymentMethod(DATA.selectedPaymentMethodId || getSelectedCustomerPaymentMethodId(), {
                force: !!DATA.selectedPaymentMethodId,
            });

            customerSelectEl.addEventListener('change', function() {
                DATA.selectedShippingAddressId = '';
                const selectedName = (customerSelectEl.value || '').trim();
                applyCustomerPaymentMethod(getSelectedCustomerPaymentMethodId(), { force: true });
                refreshShippingAddressSelect(selectedName, null);
            });
        }

        if (typeof flatpickr === 'function') {
            flatpickr('#invoice_date', {
                altInput: true,
                altFormat: 'd/m/Y',
                dateFormat: 'Y-m-d',
                locale: 'it',
                defaultDate: DATA.defaultDate || null
            });
        }
        const addBtn = document.getElementById('addItemBtn');
        if (addBtn) addBtn.addEventListener('click', () => addItemRow());

        if (isAdvanceEl) {
            if (DATA.isAdvanceInitial === true || DATA.isAdvanceInitial === 'true') {
                isAdvanceEl.checked = true;
            }
            isAdvanceEl.addEventListener('change', applyAdvanceInvoiceUiState);
        }

        if (isFinalInvoiceEl) {
            if (DATA.isFinalInitial === true || DATA.isFinalInitial === 'true') {
                isFinalInvoiceEl.checked = true;
            }
            isFinalInvoiceEl.addEventListener('change', applyAdvanceInvoiceUiState);
        }

        if (advanceAmountInputEl) {
            if (!advanceAmountInputEl.value && DATA.advanceAmountInitial) {
                advanceAmountInputEl.value = DATA.advanceAmountInitial;
            }
            advanceAmountInputEl.addEventListener('input', updateAdvanceAmountAsTotal);
        }

        if (advanceInvoicesSelectEl) {
            advanceInvoicesSelectEl.addEventListener('change', updateResidualAmount);
        }

        // Init existing product selects (edit view)
        document.querySelectorAll('select.invoice-product-select').forEach(sel => {
            initProductSelect(sel);
            if (sel.value) sel.dispatchEvent(new Event('change', { bubbles: true }));
        });

        // Modal: quick-create product
        const modalEl = document.getElementById(DATA.productModalId || 'invoiceProductModal');
        const modalForm = document.getElementById(DATA.productModalFormId || 'invoiceProductModalForm');
        const modalSaveBtn = document.getElementById(DATA.productModalSaveBtnId || 'invoiceProductModalSaveBtn');
        const modalError = document.getElementById(DATA.productModalErrorId || 'invoiceProductModalError');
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

                    document.querySelectorAll('select.invoice-product-select').forEach(sel => {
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

                    const lastSel = window.INVOICE_UI && window.INVOICE_UI.lastProductSelectEl ? window.INVOICE_UI.lastProductSelectEl : (document.querySelector('select.invoice-product-select') || null);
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

        // initialize predicted invoice number based on date
        const dateEl = document.getElementById('invoice_date');
        const dateVal = dateEl ? dateEl.value : null;
        const year = dateVal ? new Date(dateVal).getFullYear() : new Date().getFullYear();
        renderPredictedForYear(year);

        // initialize totals and recalculate existing rows
        document.querySelectorAll('#itemsBody tr.invoice-item-row-bottom').forEach(row => {
            updateNatureFieldVisibility(row);
            updateRowSubtotals(row);
        });
        updateInvoiceTotal();
        applyAdvanceInvoiceUiState();

        if (invoiceFormEl) {
            invoiceFormEl.addEventListener('submit', function(e) {
                if (isAdvanceEl && isAdvanceEl.checked) {
                    setNatureValidationMessage(null);
                    return;
                }

                if (!validateNatureRequirements()) {
                    e.preventDefault();
                }
            });
        }
    });

    const dateEl = document.getElementById('invoice_date');
    if (dateEl) {
        dateEl.addEventListener('change', function(e) {
            const val = e.target.value;
            const year = val ? new Date(val).getFullYear() : new Date().getFullYear();
            if (typeof renderPredictedForYear === 'function') renderPredictedForYear(year);
        });
    }
})();
