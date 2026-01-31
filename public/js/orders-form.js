(function() {
    const DATA = window.ORDER_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productPrices = DATA.productPrices || {};
    const productNames = DATA.productNames || {};
    const productVatRates = DATA.productVatRates || {};
    const productCatalog = Array.isArray(DATA.productCatalog) ? DATA.productCatalog : [];
    const orderSeqs = DATA.orderSeqs || {};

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

    function renderPredictedForYear(year) {
        const seqs = (orderSeqs[year] || []).map(Number);
        const maxSeq = seqs.length ? Math.max(...seqs) : 0;

        const missing = [];
        for (let i = 1; i <= maxSeq; i++) {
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
            const newSeq = maxSeq + 1;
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
            const seq = maxSeq + 1;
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

    function addItemRow(productName = '', description = '', sku = '', barcode = '', quantity = '', price = '', vat_rate = '', subtotal = '') {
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
                    <label class="form-label mb-1">Nome prodotto</label>
                    <input type="text" class="form-control" name="items[${currentIndex}][product_name]" list="products" value="${productName}" placeholder="Cerca Nome, Sku o Barcode" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">SKU</label>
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
                    <input type="number" class="form-control" name="items[${currentIndex}][quantity]" value="${quantity}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">IVA (%)</label>
                    <input type="number" step="0.01" class="form-control" name="items[${currentIndex}][vat_rate]" value="${vat_rate}">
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
        const vatEl = bottomRow.querySelector('input[name*="[vat_rate]"]');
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

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[quantity]"], input[name*="[price]"], input[name*="[vat_rate]"]')) {
            const row = e.target.closest('tr');
            if (row && row.classList && row.classList.contains('order-item-row-bottom')) {
                updateItemSubtotals(row);
                updateTotal();
            }
        }
    });

    function handleProductNameChange(e) {
        if (!e.target.matches('input[name*="[product_name]"]')) return;

        const topRow = e.target.closest('tr');
        if (!topRow) return;

        const rawValue = (e.target.value || '').trim();
        if (!rawValue) return;

        const product = resolveProductFromInput(rawValue);
        const bottomRow = findBottomRowFor(topRow);
        if (!bottomRow) return;

        // Se l'utente seleziona SKU/Barcode/Seriale dal datalist, mostriamo sempre il Nome Prodotto
        if (product && product.name && rawValue !== product.name) {
            e.target.value = product.name;
        }

        const identifier = (product && product.name) ? product.name : rawValue;

        if (product) {
            const skuInput = topRow.querySelector('input[name$="[sku]"]');
            if (skuInput && (skuInput.value ?? '') === '') skuInput.value = product.sku ?? '';
            const barcodeInput = bottomRow.querySelector('input[name$="[barcode]"]');
            if (barcodeInput && (barcodeInput.value ?? '') === '') barcodeInput.value = product.barcode ?? '';
            const descInput = topRow.querySelector('input[name$="[description]"]');
            if (descInput && (descInput.value ?? '') === '') descInput.value = product.description ?? '';

            const priceInput = bottomRow.querySelector('input[name$="[price]"]');
            if (priceInput) priceInput.value = (product.selling_price ?? productNames[identifier] ?? '');

            const vatInput = bottomRow.querySelector('input[name$="[vat_rate]"]');
            if (vatInput) vatInput.value = (product.vat_rate ?? productVatRates[identifier] ?? '');

            const qtyInput = bottomRow.querySelector('input[name$="[quantity]"]');
            if (qtyInput) qtyInput.value = 1;

            updateItemSubtotals(bottomRow);
            updateTotal();
        } else if (identifier && productNames[identifier]) {
            // fallback: old behavior for plain product name
            const price = productNames[identifier];
            const priceInput = bottomRow.querySelector('input[name$="[price]"]');
            if (priceInput) priceInput.value = price;
            const vat = productVatRates[identifier] ?? '';
            const vatInput = bottomRow.querySelector('input[name$="[vat_rate]"]');
            if (vatInput) vatInput.value = vat;
            const qtyInput = bottomRow.querySelector('input[name$="[quantity]"]');
            if (qtyInput) qtyInput.value = 1;
            updateItemSubtotals(bottomRow);
            updateTotal();
        }
    }

    // Datalist selection spesso scatena 'change' più affidabilmente di 'input'
    document.addEventListener('input', handleProductNameChange);
    document.addEventListener('change', handleProductNameChange);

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
