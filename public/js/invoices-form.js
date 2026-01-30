(function() {
    const DATA = window.INVOICE_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productPrices = DATA.productPrices || {};
    const productVatRates = DATA.productVatRates || {};
    const productCatalog = Array.isArray(DATA.productCatalog) ? DATA.productCatalog : [];

    const productIndex = {
        byName: Object.create(null),
        bySku: Object.create(null),
        byBarcode: Object.create(null),
        bySerial: Object.create(null),
    };

    if (productCatalog.length) {
        productCatalog.forEach(p => {
            if (p && p.name) productIndex.byName[String(p.name)] = p;
            if (p && p.sku) productIndex.bySku[String(p.sku)] = p;
            if (p && p.barcode) productIndex.byBarcode[String(p.barcode)] = p;
            if (p && Array.isArray(p.serials)) {
                p.serials.forEach(s => {
                    if (s) productIndex.bySerial[String(s)] = p;
                });
            }
        });
    }

    function resolveProductFromInput(inputValue) {
        const key = (inputValue ?? '').toString().trim();
        if (!key) return null;
        return productIndex.byName[key] || productIndex.bySku[key] || productIndex.byBarcode[key] || productIndex.bySerial[key] || null;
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

    function createTopRow(index, productName = '', sku = '', description = '') {
        const row = document.createElement('tr');
        row.className = 'invoice-item-row-top border-bottom-0';
        row.setAttribute('data-item-index', String(index));
        row.style.borderTop = '4px solid var(--bs-secondary)';
        row.innerHTML = `
            <td>
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label mb-1">Nome prodotto</label>
                        <input type="text" class="form-control" name="items[${index}][product_name]" list="products" value="${productName}" placeholder="Cerca Nome, Sku o Barcode" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">SKU</label>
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

    function createBottomRow(index, barcode = '', quantity = '', price = '', vat_rate = '', subtotal = '') {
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
                    <div class="col-md-2">
                        <label class="form-label mb-1">Quantità</label>
                        <input type="number" class="form-control" name="items[${index}][quantity]" value="${quantity}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">IVA (%)</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][vat_rate]" value="${vat_rate}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">Subtotale</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][subtotal]" value="${subtotal}" required readonly>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-1">Subtotale (con IVA)</label>
                        <input type="number" step="0.01" class="form-control" name="items[${index}][subtotal_with_vat]" value="" readonly>
                    </div>
                </div>
            </td>
        `;
        return row;
    }

    function addItemRow(productName = '', quantity = 1, price = 0, vat_rate = '22.00', subtotal = 0, sku = '', barcode = '', description = '') {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return;

        itemIndex = computeNextIndexFromDom();
        const topRow = createTopRow(itemIndex, productName, sku, description);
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
    }

    window.updateInvoiceTotal = updateInvoiceTotal;

    function updateRowSubtotals(row) {
        if (!row) return;
        const qty = parseFloat(row.querySelector('input[name*="[quantity]"]').value) || 0;
        const price = parseFloat(row.querySelector('input[name*="[price]"]').value) || 0;
        const vat = parseFloat(row.querySelector('input[name*="[vat_rate]"]').value) || 0;
        const base = qty * price;
        const withVat = base * (1 + (vat / 100));
        const baseInput = row.querySelector('input[name*="[subtotal]"]');
        const withVatInput = row.querySelector('input[name*="[subtotal_with_vat]"]');
        if (baseInput) baseInput.value = base.toFixed(2);
        if (withVatInput) withVatInput.value = withVat.toFixed(2);
    }

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[quantity]"], input[name*="[price]"], input[name*="[vat_rate]"]')) {
            let row = e.target.closest('tr');
            if (row && row.classList.contains('invoice-item-row-top')) {
                row = getBottomRowForTopRow(row);
            }
            updateRowSubtotals(row);
            updateInvoiceTotal();
        }
    });

    function handleProductNameChange(e) {
        if (!e.target.matches('input[name*="[product_name]"]')) return;

        const row = e.target.closest('tr');
        if (!row) return;

        const isTwoRow = row.classList.contains('invoice-item-row-top');

        const bottomRow = row.classList.contains('invoice-item-row-top')
            ? getBottomRowForTopRow(row)
            : row;

        const rawValue = (e.target.value || '').trim();
        if (!rawValue) return;

        const product = resolveProductFromInput(rawValue);

        // Se l'utente seleziona SKU/Barcode/Seriale dal datalist, mostriamo sempre il Nome Prodotto
        if (product && product.name && rawValue !== product.name) {
            e.target.value = product.name;
        }

        const productKey = (product && product.name) ? product.name : rawValue;

        if (isTwoRow) {
            if (product && bottomRow) {
                const skuInput = row.querySelector('input[name$="[sku]"]');
                if (skuInput && (skuInput.value ?? '') === '') skuInput.value = product.sku ?? '';
                const barcodeInput = bottomRow.querySelector('input[name$="[barcode]"]');
                if (barcodeInput && (barcodeInput.value ?? '') === '') barcodeInput.value = product.barcode ?? '';
                const descInput = row.querySelector('input[name$="[description]"]');
                if (descInput && (descInput.value ?? '') === '') descInput.value = product.description ?? '';

                const priceInput = bottomRow.querySelector('input[name*="[price]"]');
                if (priceInput) priceInput.value = (product.selling_price ?? productPrices[productKey] ?? '');

                const vatInput = bottomRow.querySelector('input[name*="[vat_rate]"]');
                if (vatInput) vatInput.value = (product.vat_rate ?? productVatRates[productKey] ?? '');

                const qtyInput = bottomRow.querySelector('input[name*="[quantity]"]');
                if (qtyInput && (!qtyInput.value || parseFloat(qtyInput.value) === 0)) qtyInput.value = 1;

                updateRowSubtotals(bottomRow);
                updateInvoiceTotal();
                return;
            }
        }

        if (Object.prototype.hasOwnProperty.call(productPrices, productKey)) {
            const price = productPrices[productKey];
            const priceInput = bottomRow ? bottomRow.querySelector('input[name*="[price]"]') : null;
            if (priceInput) priceInput.value = price;

            const vat = Object.prototype.hasOwnProperty.call(productVatRates, productKey)
                ? productVatRates[productKey]
                : '';
            const vatInput = bottomRow ? bottomRow.querySelector('input[name*="[vat_rate]"]') : null;
            if (vatInput) vatInput.value = vat;

            const qtyInput = bottomRow ? bottomRow.querySelector('input[name*="[quantity]"]') : null;
            if (qtyInput && (!qtyInput.value || parseFloat(qtyInput.value) === 0)) qtyInput.value = 1;

            updateRowSubtotals(bottomRow);
            updateInvoiceTotal();
        }
    }

    // Datalist selection spesso scatena 'change' più affidabilabilmente di 'input'
    document.addEventListener('input', handleProductNameChange);
    document.addEventListener('change', handleProductNameChange);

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
        const maxSeq = seqs.length ? Math.max(...seqs) : 0;

        const missing = [];
        for (let i = 1; i <= maxSeq; i++) {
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
            const newSeq = maxSeq + 1;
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
            const seq = maxSeq + 1;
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

        // initialize predicted invoice number based on date
        const dateEl = document.getElementById('invoice_date');
        const dateVal = dateEl ? dateEl.value : null;
        const year = dateVal ? new Date(dateVal).getFullYear() : new Date().getFullYear();
        renderPredictedForYear(year);

        // initialize totals and recalculate existing rows
        document.querySelectorAll('#itemsBody tr.invoice-item-row-bottom, #itemsBody tr:not(.invoice-item-row-top):not(.invoice-item-row-bottom)').forEach(row => updateRowSubtotals(row));
        updateInvoiceTotal();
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
