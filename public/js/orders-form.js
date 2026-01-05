(function() {
    const DATA = window.ORDER_DATA || {};

    let itemIndex = DATA.initialItemIndex || 0;
    const productPrices = DATA.productPrices || {};
    const productNames = DATA.productNames || {};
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

    function addItemRow(productName = '', quantity = '', price = '', subtotal = '') {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return;
        const row = document.createElement('tr');
        row.innerHTML = `
        <td>
            <input type="text" class="form-control" name="items[${itemIndex}][product_name]" list="products" value="${productName}" required>
        </td>
        <td><input type="number" class="form-control" name="items[${itemIndex}][quantity]" value="${quantity}" required></td>
        <td><input type="number" step="0.01" class="form-control" name="items[${itemIndex}][price]" value="${price}" required></td>
        <td><input type="number" step="0.01" class="form-control" name="items[${itemIndex}][subtotal]" value="${subtotal}" required readonly></td>
        <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove(); window.updateOrderTotal && window.updateOrderTotal();">Rimuovi</button></td>
    `;
        tbody.appendChild(row);
        itemIndex++;
        updateTotal();
    }

    function updateTotal() {
        const subtotals = document.querySelectorAll('input[name*="[subtotal]"]');
        let total = 0;
        subtotals.forEach(sub => {
            total += parseFloat(sub.value) || 0;
        });
        const totalEl = document.getElementById('total');
        if (totalEl) totalEl.value = total.toFixed(2);
        const totalDisplay = document.getElementById('total_display');
        if (totalDisplay) {
            try {
                const formatted = new Intl.NumberFormat('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(total);
                totalDisplay.textContent = 'Totale: € ' + formatted;
            } catch (e) {
                totalDisplay.textContent = 'Totale: € ' + (total.toFixed(2).replace('.', ','));
            }
        }
    }

    // expose updateTotal to use from inline remove button
    window.updateOrderTotal = updateTotal;

    document.addEventListener('input', function(e) {
        if (e.target.matches('input[name*="[product_name]"]')) {
            const row = e.target.closest('tr');
            const productName = e.target.value;
            if (productName && productNames[productName]) {
                const price = productNames[productName];
                row.querySelector('input[name*="[price]"]').value = price;
                row.querySelector('input[name*="[quantity]"]').value = 1;
                row.querySelector('input[name*="[subtotal]"]').value = price;
                updateTotal();
            }
        }

        if (e.target.matches('input[name*="[quantity]"], input[name*="[price]"]')) {
            const row = e.target.closest('tr');
            const quantity = parseFloat(row.querySelector('input[name*="[quantity]"]').value) || 0;
            const price = parseFloat(row.querySelector('input[name*="[price]"]').value) || 0;
            row.querySelector('input[name*="[subtotal]"]').value = (quantity * price).toFixed(2);
            updateTotal();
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
