(function() {
    const DATA = window.ORDER_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productCatalog = Array.isArray(DATA.productCatalog) ? DATA.productCatalog : [];
    const orderSeqs = DATA.orderSeqs || {};
    const orderNumbering = DATA.orderNumbering || {};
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
        const toastId = 'orderMergeToast';
        const containerId = 'orderToastContainer';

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
        const bottomRow = findBottomRowFor(topRow);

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
        const opts = ['<option value="">Cerca per Nome Codice Interno o Barcode</option>'];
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
            placeholder: 'Cerca per Nome Codice Interno o Barcode',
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
            window.ORDER_UI = window.ORDER_UI || {};
            window.ORDER_UI.lastProductSelectEl = selectEl;
            selectEl.dataset.prevValue = (selectEl.value ?? '').toString();
        });
    }

    function getBaseSequenceForYear(year) {
        const y = Number(year);
        const startYear = Number(orderNumbering.start_year);
        const configuredStart = Number(orderNumbering.order_start);
        const hasValidStart = Number.isFinite(configuredStart) && configuredStart >= 1;

        if (Number.isFinite(startYear) && startYear === y) {
            return hasValidStart ? Math.floor(configuredStart) : 1;
        }

        return 1;
    }

    function renderPredictedForYear(year) {
        const seqs = (orderSeqs[year] || []).map(Number);
        const baseSeq = getBaseSequenceForYear(year);
        const maxSeq = seqs.length ? Math.max(...seqs) : (baseSeq - 1);

        const missing = [];
        for (let i = baseSeq; i <= maxSeq; i++) {
            if (!seqs.includes(i)) missing.push(i);
        }

        const predictedInput = document.getElementById('predictedOrderInput');
        const selectContainer = document.getElementById('predictedSelectContainer');
        const selectEl = document.getElementById('predictedOrderSelect');
        const currentOrderNumber = (DATA.currentOrderNumber || '').toString();

        if (!selectEl || !predictedInput) return;

        if (missing.length > 0) {
            // build values array (missing + new) and include currentOrderNumber if applicable
            const vals = [];
            missing.forEach(n => vals.push(`ORD${year}-${String(n).padStart(6, '0')}`));
            const newSeq = Math.max(maxSeq + 1, baseSeq);
            const newVal = `ORD${year}-${String(newSeq).padStart(6, '0')}`;
            vals.push(newVal);

            if (currentOrderNumber && currentOrderNumber.startsWith(`ORD${year}-`) && !vals.includes(currentOrderNumber)) {
                vals.push(currentOrderNumber);
            }

            // sort by numeric sequence part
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

            // choose selected value: prefer currentOrderNumber when editing, else newVal
            if (currentOrderNumber && currentOrderNumber.startsWith(`ORD${year}-`)) {
                selectEl.value = currentOrderNumber;
            } else {
                selectEl.value = newVal;
            }

            selectContainer.style.display = '';
            document.getElementById('predictedDisplay').style.display = 'none';
            predictedInput.disabled = true;
            selectEl.disabled = false;
        } else {
            const seq = Math.max(maxSeq + 1, baseSeq);
            const predicted = `ORD${year}-${String(seq).padStart(6, '0')}`;
            // If editing and the current order number matches this year, show it in the select
            if (currentOrderNumber && currentOrderNumber.startsWith(`ORD${year}-`)) {
                selectEl.innerHTML = '';
                const curOpt = document.createElement('option');
                curOpt.value = currentOrderNumber;
                curOpt.textContent = currentOrderNumber;
                selectEl.appendChild(curOpt);
                selectEl.value = currentOrderNumber;
                selectContainer.style.display = '';
                document.getElementById('predictedDisplay').style.display = 'none';
                predictedInput.disabled = true;
                selectEl.disabled = false;
            } else {
                predictedInput.value = predicted;
                predictedInput.disabled = false;
                selectEl.disabled = true;
                selectContainer.style.display = 'none';
                document.getElementById('predictedDisplay').style.display = '';
            }
        }
    }

    function addItemRow(productId = '', description = '', sku = '', barcode = '', quantity = '', price = '', vat_rate = '', subtotal = '') {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return;
        const currentIndex = itemIndex;

        const row = document.createElement('tr');
        row.className = 'order-item-row-top border-bottom-0';
        row.dataset.itemIndex = String(currentIndex);
        row.style.borderTop = '4px solid var(--bs-secondary)';
        row.innerHTML = `
        <td>
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label mb-1">Prodotto</label>
                    <select class="form-control order-product-select" name="items[${currentIndex}][product_id]" required>
                        ${buildProductOptionsHtml(productId)}
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">Codice Interno</label>
                    <input type="text" class="form-control" name="items[${currentIndex}][sku]" value="${sku}">
                </div>
                <div class="col-md-7">
                    <label class="form-label mb-1">Descrizione</label>
                    <input type="text" class="form-control" name="items[${currentIndex}][description]" value="${description}">
                </div>
            </div>
        </td>
        <td style="width:1%;white-space:nowrap;">
            <button type="button" class="btn btn-danger btn-sm" onclick="window.removeOrderItemRows && window.removeOrderItemRows(this);">Rimuovi</button>
        </td>
    `;

        const detailsRow = document.createElement('tr');
        detailsRow.className = 'order-item-row-bottom table-light border-top-0';
        detailsRow.style.borderBottom = '4px solid var(--bs-secondary)';
        detailsRow.dataset.itemIndex = String(currentIndex);
        detailsRow.innerHTML = `
        <td colspan="2">
            <div class="row g-2">
                <div class="col-md-2">
                    <label class="form-label mb-1">Barcode</label>
                    <input type="text" class="form-control" name="items[${currentIndex}][barcode]" value="${barcode}">
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">Prezzo</label>
                    <input type="number" step="0.01" class="form-control" name="items[${currentIndex}][price]" value="${price}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">Quantità</label>
                    <input type="number" step="0.001" min="0.001" class="form-control" name="items[${currentIndex}][quantity]" value="${quantity}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">IVA (%)</label>
                    <select class="form-select" name="items[${currentIndex}][vat_rate]">
                        ${renderVatRateOptions(vat_rate)}
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">Subtotale</label>
                    <input type="number" step="0.01" class="form-control" name="items[${currentIndex}][subtotal]" value="${subtotal}" required readonly>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">Subtotale (con IVA)</label>
                    <input type="number" step="0.01" class="form-control" name="items[${currentIndex}][subtotal_with_vat]" value="" readonly>
                </div>
            </div>
        </td>
    `;

        // Inserisci in alto (prima dei precedenti elementi)
        if (tbody.firstElementChild) {
            tbody.insertBefore(detailsRow, tbody.firstElementChild);
            tbody.insertBefore(row, detailsRow);
        } else {
            tbody.appendChild(row);
            tbody.appendChild(detailsRow);
        }

        const productSelect = row.querySelector('select.order-product-select');
        if (productSelect) {
            initProductSelect(productSelect);
            if (productSelect.value) {
                productSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        itemIndex++;
        updateTotal();
    }

    function findBottomRowFor(topRow) {
        if (!topRow) return null;
        const idx = topRow.dataset.itemIndex;
        if (!idx) {
            const next = topRow.nextElementSibling;
            return next && next.classList && next.classList.contains('order-item-row-bottom') ? next : null;
        }
        return document.querySelector(`tr.order-item-row-bottom[data-item-index="${idx}"]`);
    }

    function removeItemRowsForButton(buttonEl) {
        const topRow = buttonEl ? buttonEl.closest('tr') : null;
        if (!topRow) return;
        const idx = topRow.dataset.itemIndex;
        const bottomRow = findBottomRowFor(topRow);
        if (bottomRow) bottomRow.remove();
        topRow.remove();

        if (!idx) {
            const next = topRow.nextElementSibling;
            if (next && next.classList && next.classList.contains('order-item-row-bottom')) {
                next.remove();
            }
        }

        updateTotal();
    }

    window.removeOrderItemRows = removeItemRowsForButton;

    function updateTotal() {
        const subtotals = document.querySelectorAll('input[name$="[subtotal]"]');
        const subtotalsWithVat = document.querySelectorAll('input[name$="[subtotal_with_vat]"]');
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

    // expose updateTotal to use from inline remove button
    window.updateOrderTotal = updateTotal;

    function updateItemSubtotals(bottomRow) {
        if (!bottomRow) return;
        const qtyEl = bottomRow.querySelector('input[name*="[quantity]"]');
        const priceEl = bottomRow.querySelector('input[name*="[price]"]');
        const vatEl = bottomRow.querySelector('[name*="[vat_rate]"]');
        const qty = parseFloat(qtyEl ? qtyEl.value : '') || 0;
        const price = parseFloat(priceEl ? priceEl.value : '') || 0;
        const vat = parseFloat(vatEl ? vatEl.value : '') || 0;
        const base = qty * price;
        const withVat = base * (1 + (vat / 100));
        const baseInput = bottomRow.querySelector('input[name$="[subtotal]"]');
        const withVatInput = bottomRow.querySelector('input[name$="[subtotal_with_vat]"]');
        if (baseInput) baseInput.value = base.toFixed(2);
        if (withVatInput) withVatInput.value = withVat.toFixed(2);
    }

    function getProductIdForTopRow(topRow) {
        const selectEl = topRow ? topRow.querySelector('select[name*="[product_id]"]') : null;
        return selectEl && selectEl.value != null ? String(selectEl.value) : '';
    }

    function findTopRowByProductId(productId, excludeTopRow = null) {
        const pid = productId != null ? String(productId) : '';
        if (!pid) return null;

        const rows = document.querySelectorAll('tr.order-item-row-top');
        for (const topRow of rows) {
            if (excludeTopRow && topRow === excludeTopRow) continue;
            if (getProductIdForTopRow(topRow) === pid) return topRow;
        }
        return null;
    }

    function incrementQuantityForTopRow(topRow, amount = 1) {
        const bottomRow = findBottomRowFor(topRow);
        if (!bottomRow) return;

        const qtyInput = bottomRow.querySelector('input[name*="[quantity]"]');
        if (!qtyInput) return;

        const current = parseFloat(qtyInput.value);
        const base = Number.isFinite(current) ? current : 0;
        qtyInput.value = String(base + amount);

        updateItemSubtotals(bottomRow);
        updateTotal();
    }

    function focusTopRow(topRow) {
        if (!topRow) return;
        const bottomRow = findBottomRowFor(topRow);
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
        const bottomRow = findBottomRowFor(topRow);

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

        const subtotalInput = rowForDetails.querySelector('input[name*="[subtotal]"]');
        if (subtotalInput) subtotalInput.value = '';

        const subtotalWithVatInput = rowForDetails.querySelector('input[name*="[subtotal_with_vat]"]');
        if (subtotalWithVatInput) subtotalWithVatInput.value = '';

        updateTotal();
    }

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[quantity]"], input[name*="[price]"]')) {
            const row = e.target.closest('tr');
            if (row && row.classList && row.classList.contains('order-item-row-bottom')) {
                updateItemSubtotals(row);
                updateTotal();
            }
        }
    });

    document.addEventListener('change', function(e) {
        if (!e.target.matches('select[name*="[vat_rate]"]')) return;
        const row = e.target.closest('tr');
        if (row && row.classList && row.classList.contains('order-item-row-bottom')) {
            updateItemSubtotals(row);
            updateTotal();
        }
    });

    function handleProductSelectChange(e) {
        if (!e.target.matches('select[name*="[product_id]"]')) return;
        if (suppressProductSelectChange) return;
        const topRow = e.target.closest('tr');
        if (!topRow) return;
        const bottomRow = findBottomRowFor(topRow);
        const selectedId = (e.target.value ?? '').toString();

        if (MERGE_DUPLICATE_PRODUCTS && selectedId) {
            const existingTopRow = findTopRowByProductId(selectedId, topRow);
            if (existingTopRow) {
                suppressProductSelectChange = true;
                try {
                    incrementQuantityForTopRow(existingTopRow, 1);
                    focusTopRow(existingTopRow);

                    const name = getSelectedProductNameFromTopRow(existingTopRow, selectedId) || 'Prodotto';
                    showActionToast(`${name} già presente: quantità incrementata (+1).`);
                    highlightMergedRows(existingTopRow);

                    clearItemRows(topRow);
                } finally {
                    setTimeout(() => { suppressProductSelectChange = false; }, 0);
                }
                return;
            }
        }

        if (!bottomRow) return;
        const product = selectedId ? (productIndex.byId[selectedId] || null) : null;
        if (!product) return;

        const descInput = topRow.querySelector('input[name*="[description]"]');
        if (descInput) descInput.value = product.description || '';

        const skuInput = topRow.querySelector('input[name*="[sku]"]');
        if (skuInput) skuInput.value = product.sku || '';

        const barcodeInput = bottomRow.querySelector('input[name*="[barcode]"]');
        if (barcodeInput) barcodeInput.value = product.barcode || '';

        const priceInput = bottomRow.querySelector('input[name*="[price]"]');
        if (priceInput && product.selling_price != null) priceInput.value = product.selling_price;

        const vatInput = bottomRow.querySelector('[name*="[vat_rate]"]');
        if (vatInput && product.vat_rate != null) vatInput.value = normalizeVatRateValue(product.vat_rate);

        const qtyInput = bottomRow.querySelector('input[name*="[quantity]"]');
        if (qtyInput && (!qtyInput.value || parseFloat(qtyInput.value) === 0)) qtyInput.value = 1;

        updateItemSubtotals(bottomRow);
        updateTotal();

        e.target.dataset.prevValue = selectedId;
    }

    document.addEventListener('change', handleProductSelectChange);

    document.addEventListener('DOMContentLoaded', function() {
        // init flatpickr
        if (typeof flatpickr === 'function') {
            flatpickr('#order_date', {
                altInput: true,
                altFormat: 'd/m/Y',
                dateFormat: 'Y-m-d',
                locale: 'it',
                defaultDate: DATA.defaultDate || null
            });
        }

        const dateEl = document.getElementById('order_date');
        const dateVal = dateEl ? dateEl.value : null;
        const year = dateVal ? new Date(dateVal).getFullYear() : new Date().getFullYear();
        renderPredictedForYear(year);

        const addBtn = document.getElementById('addItemBtn');
        if (addBtn) addBtn.addEventListener('click', () => addItemRow());

        document.querySelectorAll('select.order-product-select').forEach(initProductSelect);

        // Modal: quick-create product
        const modalId = DATA.productModalId || 'orderProductModal';
        const formId = DATA.productModalFormId || 'orderProductModalForm';
        const errorId = DATA.productModalErrorId || 'orderProductModalError';
        const saveBtnId = DATA.productModalSaveBtnId || 'orderProductModalSaveBtn';

        const modalEl = document.getElementById(modalId);
        const modalForm = document.getElementById(formId);
        const modalSaveBtn = document.getElementById(saveBtnId);
        const modalError = document.getElementById(errorId);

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

                    document.querySelectorAll('select.order-product-select').forEach(sel => {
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

                    const lastSel = window.ORDER_UI && window.ORDER_UI.lastProductSelectEl ? window.ORDER_UI.lastProductSelectEl : (document.querySelector('select.order-product-select') || null);
                    if (lastSel) {
                        if (lastSel._tom) {
                            lastSel._tom.setValue(String(created.id), true);
                        } else {
                            lastSel.value = String(created.id);
                            lastSel.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }

                    modalForm.reset();
                    const isActive = modalForm.querySelector('#quoteProductIsActive');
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

        updateTotal();
    });

    const dateEl = document.getElementById('order_date');
    if (dateEl) {
        dateEl.addEventListener('change', function(e) {
            const val = e.target.value;
            const year = val ? new Date(val).getFullYear() : new Date().getFullYear();
            renderPredictedForYear(year);
        });
    }

})();
