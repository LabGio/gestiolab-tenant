(function() {
    const DATA = window.ORDER_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productPrices = DATA.productPrices || {};
    const productNames = DATA.productNames || {};
    const productVatRates = DATA.productVatRates || {};
    const orderSeqs = DATA.orderSeqs || {};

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
        <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove(); window.updateOrderTotal && window.updateOrderTotal();">Rimuovi</button></td>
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

    // expose updateTotal to use from inline remove button
    window.updateOrderTotal = updateTotal;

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
