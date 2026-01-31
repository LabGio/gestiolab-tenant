(function() {
    const DATA = window.QUOTE_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productPrices = DATA.productPrices || {};
    const productNames = DATA.productNames || {};
    const productVatRates = DATA.productVatRates || {};
    const productCatalog = Array.isArray(DATA.productCatalog) ? DATA.productCatalog : [];
    const quoteSeqs = DATA.quoteSeqs || {};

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
        const seqs = (quoteSeqs[year] || []).map(Number);
        const maxSeq = seqs.length ? Math.max(...seqs) : 0;

        const missing = [];
        for (let i = 1; i <= maxSeq; i++) {
            if (!seqs.includes(i)) missing.push(i);
        }

        const predictedInput = document.getElementById('predictedQuoteInput');
        const selectContainer = document.getElementById('predictedSelectContainer');
        const selectEl = document.getElementById('predictedQuoteSelect');
        const currentQuoteNumber = (DATA.currentQuoteNumber || '').toString();

        if (!selectEl || !predictedInput) return;

        if (missing.length > 0) {
            const vals = [];
            missing.forEach(n => vals.push(`QUO${year}-${String(n).padStart(6, '0')}`));
            const newSeq = maxSeq + 1;
            const newVal = `QUO${year}-${String(newSeq).padStart(6, '0')}`;
            vals.push(newVal);

            if (currentQuoteNumber && currentQuoteNumber.startsWith(`QUO${year}-`) && !vals.includes(currentQuoteNumber)) {
                vals.push(currentQuoteNumber);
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

            if (currentQuoteNumber && currentQuoteNumber.startsWith(`QUO${year}-`)) {
                selectEl.value = currentQuoteNumber;
            } else {
                selectEl.value = newVal;
            }

            selectContainer.style.display = '';
            document.getElementById('predictedDisplay').style.display = 'none';
            predictedInput.disabled = true;
            selectEl.disabled = false;
        } else {
            const seq = maxSeq + 1;
            const predicted = `QUO${year}-${String(seq).padStart(6, '0')}`;
            if (currentQuoteNumber && currentQuoteNumber.startsWith(`QUO${year}-`)) {
                selectEl.innerHTML = '';
                const curOpt = document.createElement('option');
                curOpt.value = currentQuoteNumber;
                curOpt.textContent = currentQuoteNumber;
                selectEl.appendChild(curOpt);
                selectEl.value = currentQuoteNumber;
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
        row.className = 'quote-item-row-top border-bottom-0';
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
            <button type="button" class="btn btn-danger btn-sm" onclick="window.removeQuoteItemRows && window.removeQuoteItemRows(this);">Rimuovi</button>
        </td>
    `;

        const detailsRow = document.createElement('tr');
        detailsRow.className = 'quote-item-row-bottom table-light border-top-0';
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

        // Se c'è un valore, settalo
        itemIndex++;
        updateTotal();
    }

    function findBottomRowFor(topRow) {
        if (!topRow) return null;
        const idx = topRow.dataset.itemIndex;
        if (!idx) {
            const next = topRow.nextElementSibling;
            return next && next.classList && next.classList.contains('quote-item-row-bottom') ? next : null;
        }
        return document.querySelector(`tr.quote-item-row-bottom[data-item-index="${idx}"]`);
    }

    function removeItemRowsForButton(buttonEl) {
        const topRow = buttonEl ? buttonEl.closest('tr') : null;
        if (!topRow) return;
        const idx = topRow.dataset.itemIndex;
        const bottomRow = findBottomRowFor(topRow);
        if (bottomRow) bottomRow.remove();
        topRow.remove();

        // Extra safety: se non c'è dataset, prova a rimuovere la riga successiva se è bottom
        if (!idx) {
            const next = topRow.nextElementSibling;
            if (next && next.classList && next.classList.contains('quote-item-row-bottom')) {
                next.remove();
            }
        }

        updateTotal();
    }

    window.removeQuoteItemRows = removeItemRowsForButton;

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

    window.updateQuoteTotal = updateTotal;

    function updateItemSubtotals(bottomRow) {
        const qty = parseFloat(bottomRow.querySelector('input[name*="[quantity]"]').value) || 0;
        const price = parseFloat(bottomRow.querySelector('input[name*="[price]"]').value) || 0;
        const vat = parseFloat(bottomRow.querySelector('input[name*="[vat_rate]"]').value) || 0;
        const base = qty * price;
        const withVat = base * (1 + (vat / 100));
        const baseInput = bottomRow.querySelector('input[name*="[subtotal]"]');
        const withVatInput = bottomRow.querySelector('input[name*="[subtotal_with_vat]"]');
        if (baseInput) baseInput.value = base.toFixed(2);
        if (withVatInput) withVatInput.value = withVat.toFixed(2);
    }

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[quantity]"], input[name*="[price]"], input[name*="[vat_rate]"]')) {
            const anyRow = e.target.closest('tr');
            if (!anyRow) return;
            const idx = anyRow.dataset.itemIndex;
            const topRow = idx ? document.querySelector(`tr.quote-item-row-top[data-item-index="${idx}"]`) : anyRow;
            const bottomRow = idx ? document.querySelector(`tr.quote-item-row-bottom[data-item-index="${idx}"]`) : anyRow;
            if (bottomRow) updateItemSubtotals(bottomRow);
            updateTotal();
        }
    });

    function handleProductNameChange(e) {
        if (!e.target.matches('input[name*="[product_name]"]')) return;
        const row = e.target.closest('tr');
        if (!row) return;

        const bottomRow = findBottomRowFor(row);

        const rawValue = e.target.value;
        const resolved = resolveProductFromInput(rawValue);

        // Se l'utente ha selezionato barcode/seriale, normalizziamo al nome prodotto
        if (resolved && resolved.name && rawValue !== resolved.name) {
            e.target.value = resolved.name;
        }

        const productKey = resolved && resolved.name ? resolved.name : rawValue;

        // Descrizione / SKU / Barcode: quando cambio prodotto, aggiorna sempre
        const descInput = row.querySelector('input[name*="[description]"]');
        if (descInput && resolved) descInput.value = resolved.description || '';

        const skuInput = row.querySelector('input[name*="[sku]"]');
        if (skuInput && resolved) skuInput.value = resolved.sku || '';

        const barcodeInput = (bottomRow || row).querySelector('input[name*="[barcode]"]');
        if (barcodeInput && resolved) barcodeInput.value = resolved.barcode || '';

        // Prezzo / IVA: priorità al catalogo completo, fallback alle map legacy
        const resolvedPrice = resolved && resolved.selling_price != null ? resolved.selling_price : (productNames[productKey] ?? null);
        const resolvedVat = resolved && resolved.vat_rate != null ? resolved.vat_rate : (productVatRates[productKey] ?? null);

        if (productKey && resolvedPrice != null) {
            const priceInput = (bottomRow || row).querySelector('input[name*="[price]"]');
            if (priceInput) priceInput.value = resolvedPrice;

            const vatInput = (bottomRow || row).querySelector('input[name*="[vat_rate]"]');
            if (vatInput && resolvedVat != null) vatInput.value = resolvedVat;

            const qtyInput = (bottomRow || row).querySelector('input[name*="[quantity]"]');
            if (qtyInput && (!qtyInput.value || parseFloat(qtyInput.value) === 0)) qtyInput.value = 1;

            if (bottomRow) updateItemSubtotals(bottomRow);
            updateTotal();
        }
    }

    // Datalist selection spesso scatena 'change' più affidabilmente di 'input'
    document.addEventListener('input', handleProductNameChange);
    document.addEventListener('change', handleProductNameChange);

    document.addEventListener('DOMContentLoaded', function() {
        if (typeof flatpickr === 'function') {
            flatpickr('#quote_date', {
                altInput: true,
                altFormat: 'd/m/Y',
                dateFormat: 'Y-m-d',
                locale: 'it',
                defaultDate: DATA.defaultDate || null
            });
        }

        const dateEl = document.getElementById('quote_date');
        const dateVal = dateEl ? dateEl.value : null;
        const year = dateVal ? new Date(dateVal).getFullYear() : new Date().getFullYear();
        renderPredictedForYear(year);

        const addBtn = document.getElementById('addItemBtn');
        if (addBtn) addBtn.addEventListener('click', () => addItemRow());

        updateTotal();
    });

    const dateEl = document.getElementById('quote_date');
    if (dateEl) {
        dateEl.addEventListener('change', function(e) {
            const val = e.target.value;
            const year = val ? new Date(val).getFullYear() : new Date().getFullYear();
            renderPredictedForYear(year);
        });
    }

})();
