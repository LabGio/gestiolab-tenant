(function() {
    const DATA = window.DDT_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productPrices = DATA.productPrices || {};
    const productVatRates = DATA.productVatRates || {};

    function addItemRow(productName = '', quantity = '', price = '', vat_rate = '', subtotal = '') {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return;
        const row = document.createElement('tr');
        row.innerHTML = `
        <td>
            <input type="text" class="form-control" name="items[${itemIndex}][product_name]" list="products" value="${productName}" required>
        </td>
        <td><input type="number" class="form-control" name="items[${itemIndex}][quantity]" value="${quantity}" required></td>
        <td><input type="number" step="0.01" class="form-control" name="items[${itemIndex}][price]" value="${price}" required></td>
        <td><input type="number" step="0.01" class="form-control" name="items[${itemIndex}][vat_rate]" value="${vat_rate}"></td>
        <td><input type="number" step="0.01" class="form-control" name="items[${itemIndex}][subtotal]" value="${subtotal}" required readonly></td>
        <td><input type="number" step="0.01" class="form-control" name="items[${itemIndex}][subtotal_with_vat]" value="" readonly></td>
        <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove(); window.updateDdtTotal && window.updateDdtTotal();">Rimuovi</button></td>
    `;
        tbody.appendChild(row);

        // Se c'è un valore, settalo
        if (productName) {
            const input = row.querySelector('input[name*="[product_name]"]');
            if (input) input.value = productName;
        }

        itemIndex++;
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
            const row = e.target.closest('tr');
            updateRowSubtotals(row);
            updateDdtTotal();
        }
    });

    // Autocompilazione prodotto (datalist): usa 'input' come negli altri documenti
    document.addEventListener('input', function(e) {
        if (!e.target.matches('input[name*="[product_name]"]')) return;

        const row = e.target.closest('tr');
        if (!row) return;

        const productName = (e.target.value || '').trim();
        if (!productName) return;

        if (Object.prototype.hasOwnProperty.call(productPrices, productName)) {
            const price = productPrices[productName];
            const priceInput = row.querySelector('input[name*="[price]"]');
            if (priceInput) priceInput.value = price;

            const vat = Object.prototype.hasOwnProperty.call(productVatRates, productName)
                ? productVatRates[productName]
                : '';
            const vatInput = row.querySelector('input[name*="[vat_rate]"]');
            if (vatInput) vatInput.value = vat;

            const qtyInput = row.querySelector('input[name*="[quantity]"]');
            if (qtyInput && (!qtyInput.value || parseFloat(qtyInput.value) === 0)) qtyInput.value = 1;

            updateRowSubtotals(row);
            updateDdtTotal();
        }
    });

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
        // handle predicted DDT number
        function renderPredictedForYear(year) {
            const seqs = (DATA.ddtSeqs && DATA.ddtSeqs[year]) ? (DATA.ddtSeqs[year].map(Number)) : [];
            const maxSeq = seqs.length ? Math.max(...seqs) : 0;

            const missing = [];
            for (let i = 1; i <= maxSeq; i++) {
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
                const newSeq = maxSeq + 1;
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
                const seq = maxSeq + 1;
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

        const addBtn = document.getElementById('addItemBtn');
        if (addBtn) addBtn.addEventListener('click', () => addItemRow());

        // initialize predicted DDT number based on date
        const dateEl = document.getElementById('ddt_date');
        const dateVal = dateEl ? dateEl.value : null;
        const year = dateVal ? new Date(dateVal).getFullYear() : new Date().getFullYear();
        renderPredictedForYear(year);

        // initialize totals and recalculate existing rows
        document.querySelectorAll('#itemsBody tr').forEach(row => updateRowSubtotals(row));
        updateDdtTotal();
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
