(function () {
    const DATA = window.INVOICE_DATA || window.INVOICE_BARCODE_DATA || {};
    const productCatalog = Array.isArray(DATA.productCatalog) ? DATA.productCatalog : [];

    const barcodeInput = document.getElementById('barcode_scan');
    const focusLockEl = document.getElementById('focus_lock');
    const clearBtn = document.getElementById('clear_items');
    const errorEl = document.getElementById('barcode_error');

    if (!barcodeInput) return;

    function normalizeCode(value) {
        return (value == null ? '' : String(value)).trim();
    }

    function toNumber(value, fallback = 0) {
        const n = typeof value === 'number' ? value : parseFloat(String(value ?? '').replace(',', '.'));
        return Number.isFinite(n) ? n : fallback;
    }

    function showError(message) {
        if (!errorEl) return;
        if (!message) {
            errorEl.style.display = 'none';
            errorEl.textContent = '';
            return;
        }
        errorEl.textContent = message;
        errorEl.style.display = '';
    }

    function focusBarcodeSoon() {
        if (!focusLockEl || !focusLockEl.checked) return;
        setTimeout(() => {
            try {
                barcodeInput.focus({ preventScroll: true });
            } catch (e) {
                barcodeInput.focus();
            }
        }, 0);
    }

    function findProductByCode(code) {
        const c = normalizeCode(code);
        if (!c) return null;

        // barcode match first
        let p = productCatalog.find(x => x && normalizeCode(x.barcode) === c);
        if (p) return p;

        // fallback: allow scanning SKU
        p = productCatalog.find(x => x && normalizeCode(x.sku) === c);
        return p || null;
    }

    function getTopRows() {
        return Array.from(document.querySelectorAll('#itemsBody tr.invoice-item-row-top'));
    }

    function getBottomRowForTopRow(topRow) {
        if (!topRow) return null;
        const idx = topRow.getAttribute('data-item-index');
        const next = topRow.nextElementSibling;
        if (next && next.classList && next.classList.contains('invoice-item-row-bottom') && next.getAttribute('data-item-index') === idx) {
            return next;
        }
        const tbody = document.getElementById('itemsBody');
        if (!tbody || !idx) return null;
        // idx is generated as a numeric identifier by invoices-form.js; keep selector simple.
        try {
            return tbody.querySelector(`tr.invoice-item-row-bottom[data-item-index="${idx}"]`);
        } catch (e) {
            return null;
        }
    }

    function lockProductSelect(topRow, productId) {
        if (!topRow) return;
        const selectEl = topRow.querySelector('select[name*="[product_id]"]');
        if (!selectEl) return;

        // Disable UI selection, but keep value submitted via hidden input.
        const hiddenName = selectEl.getAttribute('name');
        if (hiddenName) {
            let hidden = topRow.querySelector('input[type="hidden"][data-role="locked-product-id"]');
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.setAttribute('data-role', 'locked-product-id');
                hidden.name = hiddenName;
                topRow.appendChild(hidden);
            }
            hidden.value = productId != null ? String(productId) : (selectEl.value ?? '').toString();
        }

        try {
            if (selectEl._tom && typeof selectEl._tom.disable === 'function') {
                selectEl._tom.disable();
            }
        } catch (e) {
            // ignore
        }

        selectEl.disabled = true;
    }

    function lockSkuAndBarcode(topRow) {
        if (!topRow) return;

        const skuInput = topRow.querySelector('input[name*="[sku]"]');
        if (skuInput) {
            skuInput.readOnly = true;
            skuInput.classList.add('bg-light');
        }

        const bottomRow = getBottomRowForTopRow(topRow);
        const barcodeInputEl = (bottomRow || topRow).querySelector('input[name*="[barcode]"]');
        if (barcodeInputEl) {
            barcodeInputEl.readOnly = true;
            barcodeInputEl.classList.add('bg-light');
        }
    }

    function lockRowForProductId(productId) {
        const pid = productId != null ? String(productId) : '';
        if (!pid) return;

        const topRows = getTopRows();
        topRows.forEach((topRow) => {
            const selectEl = topRow.querySelector('select[name*="[product_id]"]');
            if (!selectEl) return;
            if ((selectEl.value ?? '').toString() !== pid) return;

            lockProductSelect(topRow, pid);
            lockSkuAndBarcode(topRow);
        });
    }

    function getProductIdFromTopRow(topRow) {
        if (!topRow) return '';
        const locked = topRow.querySelector('input[type="hidden"][data-role="locked-product-id"]');
        const lockedVal = locked && locked.value != null ? String(locked.value) : '';
        if (lockedVal) return lockedVal;

        const selectEl = topRow.querySelector('select[name*="[product_id]"]');
        return selectEl && selectEl.value != null ? String(selectEl.value) : '';
    }

    function findExistingTopRowByProductId(productId) {
        const pid = productId != null ? String(productId) : '';
        if (!pid) return null;
        const rows = getTopRows();
        for (const topRow of rows) {
            if (getProductIdFromTopRow(topRow) === pid) return topRow;
        }
        return null;
    }

    function incrementQuantityForTopRow(topRow, amount = 1) {
        const bottomRow = getBottomRowForTopRow(topRow);
        if (!bottomRow) return false;

        const qtyInput = bottomRow.querySelector('input[name*="[quantity]"]');
        if (!qtyInput) return false;

        const current = parseFloat(qtyInput.value);
        const base = Number.isFinite(current) ? current : 0;
        qtyInput.value = String(base + amount);
        qtyInput.dispatchEvent(new Event('input', { bubbles: true }));
        if (typeof window.updateInvoiceTotal === 'function') window.updateInvoiceTotal();
        return true;
    }
    function clickAddItem() {
        const addBtn = document.getElementById('addItemBtn');
        if (!addBtn) return false;
        addBtn.click();
        return true;
    }

    function getLastProductSelect() {
        const selects = document.querySelectorAll('#itemsBody select.invoice-product-select');
        return selects && selects.length ? selects[selects.length - 1] : null;
    }

    function setProductOnSelect(selectEl, productId) {
        if (!selectEl) return;
        const id = productId != null ? String(productId) : '';
        if (!id) return;

        // invoices-form.js initializes TomSelect and stores instance in selectEl._tom
        if (selectEl._tom && typeof selectEl._tom.setValue === 'function') {
            // Do not set silent=true: we need invoices-form.js change handlers to run.
            selectEl._tom.setValue(id);
            return;
        }

        selectEl.value = id;
        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function onScan(code) {
        const c = normalizeCode(code);
        if (!c) return;

        const product = findProductByCode(c);
        if (!product || product.id == null) {
            showError(`Barcode non trovato: ${c}`);
            return;
        }

        // Barcode-first UX: if product already present, just increment quantity.
        const existingTopRow = findExistingTopRowByProductId(product.id);
        if (existingTopRow) {
            showError('');
            incrementQuantityForTopRow(existingTopRow, 1);
            focusBarcodeSoon();
            return;
        }

        showError('');

        // Add a new "Elemento" using the same UI as create (invoices-form.js).
        // Duplicate products are merged by invoices-form.js automatically.
        if (!clickAddItem()) {
            showError('Impossibile aggiungere un elemento: pulsante non trovato.');
            return;
        }

        const selectEl = getLastProductSelect();
        setProductOnSelect(selectEl, product.id);

        // After invoices-form.js fills the fields, lock Prodotto/SKU/Barcode.
        setTimeout(() => {
            lockRowForProductId(product.id);
            focusBarcodeSoon();
        }, 0);
    }

    // Focus behavior
    barcodeInput.addEventListener('blur', () => {
        focusBarcodeSoon();
    });

    document.addEventListener('mousedown', () => {
        focusBarcodeSoon();
    });

    // Scan handling (barcode scanners usually append Enter)
    barcodeInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const code = barcodeInput.value;
            barcodeInput.value = '';
            onScan(code);
            focusBarcodeSoon();
        }
    });

    barcodeInput.addEventListener('input', () => {
        // Avoid stale errors: if user starts scanning again, clear error.
        if (errorEl && errorEl.style.display !== 'none') showError('');
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            const itemsBody = document.getElementById('itemsBody');
            if (itemsBody) itemsBody.innerHTML = '';
            if (typeof window.updateInvoiceTotal === 'function') window.updateInvoiceTotal();
            showError('');
            focusBarcodeSoon();
        });
    }

    if (focusLockEl) {
        focusLockEl.addEventListener('change', () => {
            focusBarcodeSoon();
        });
    }

    // If user manually selects a product (or barcode triggers it), lock fields for that row.
    document.addEventListener('change', (e) => {
        const target = e && e.target ? e.target : null;
        if (!target || !target.matches || !target.matches('select[name*="[product_id]"]')) return;
        const val = (target.value ?? '').toString();
        if (!val) return;

        const topRow = target.closest('tr.invoice-item-row-top');
        if (!topRow) return;

        setTimeout(() => {
            lockProductSelect(topRow, val);
            lockSkuAndBarcode(topRow);
            focusBarcodeSoon();
        }, 0);
    });

    // Initial lock for any pre-filled rows (e.g. after validation errors).
    getTopRows().forEach((topRow) => {
        const selectEl = topRow.querySelector('select[name*="[product_id]"]');
        const val = (selectEl && selectEl.value != null) ? String(selectEl.value) : '';
        if (!val) return;
        lockProductSelect(topRow, val);
        lockSkuAndBarcode(topRow);
    });

    focusBarcodeSoon();
})();
