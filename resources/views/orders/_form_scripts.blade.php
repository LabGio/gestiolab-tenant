<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<!-- Tom Select for searchable select (prevent creating new options) -->
<link href="https://cdn.jsdelivr.net/npm/tom-select/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>

<script>
    @php($formVatRates = ($vatRates ?? collect([0, 4, 5, 10, 22]))->values())
    window.ORDER_DATA = {
        initialItemIndex: {{ isset($order) ? $order->items->count() : 0 }},
        productPrices: @json($products->pluck('selling_price', 'id')),
        productNames: @json($products->pluck('selling_price', 'name')),
        productVatRates: @json($products->pluck('vat_rate', 'name')),
        productCatalog: @json($productCatalog ?? []),
        vatRates: @json($formVatRates),
        orderSeqs: @json($orderSeqs ?? []),
        orderNumbering: @json($orderNumberingConfig ?? null),
        productStoreUrl: "{{ route('products.store') }}",
        csrfToken: "{{ csrf_token() }}",
        productModalId: "orderProductModal",
        productModalFormId: "orderProductModalForm",
        productModalErrorId: "orderProductModalError",
        productModalSaveBtnId: "orderProductModalSaveBtn",
        defaultDate: "{{ old('order_date', isset($order) ? $order->order_date : now()->toDateString()) }}",
        currentOrderNumber: "{{ old('order_number', $order->order_number ?? '') }}"
    };
</script>

<script src="{{ asset('js/orders-form.js') }}"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const custEl = document.getElementById('customer_name');
        if (custEl && typeof TomSelect !== 'undefined') {
            new TomSelect(custEl, {
                create: false,
                allowEmptyOption: true,
                maxOptions: 1000,
                placeholder: '-- Seleziona un cliente --'
            });
        }
    });
</script>

@include('partials.unsaved_changes_warning')
