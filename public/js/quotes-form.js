(function() {
    const DATA = window.QUOTE_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productPrices = DATA.productPrices || {};
    const productNames = DATA.productNames || {};
    const productVatRates = DATA.productVatRates || {};
    const quoteSeqs = DATA.quoteSeqs || {};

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
        <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove(); window.updateQuoteTotal && window.updateQuoteTotal();">Rimuovi</button></td>
    `;
        tbody.appendChild(row);

        // Se c'è un valore, settalo
        if (productName) {
            const input = row.querySelector('input[name*="[product_name]"]');
            if (input) input.value = productName;
        }

        itemIndex++;
        updateTotal();
    }

    function updateTotal() {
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

    window.updateQuoteTotal = updateTotal;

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
            updateTotal();
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[product_name]"]')) {
            const row = e.target.closest('tr');
            const productName = e.target.value;
            if (productName && productNames[productName]) {
                const price = productNames[productName];
                row.querySelector('input[name*="[price]"]').value = price;
                const vat = productVatRates[productName] ?? '';
                const vatInput = row.querySelector('input[name*="[vat_rate]"]');
                if (vatInput) vatInput.value = vat;
                row.querySelector('input[name*="[quantity]"]').value = 1;
                updateRowSubtotals(row);
                updateTotal();
            }
        }
    });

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
